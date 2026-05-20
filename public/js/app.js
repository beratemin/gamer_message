/**
 * GamerMessage — client (ES modules / JavaScript)
 * Real-time text via long-poll; voice via WebRTC mesh + PHP signaling.
 */

const api = (path, opts = {}) =>
  fetch(path, {
    credentials: "include",
    headers: { "Content-Type": "application/json", ...(opts.headers || {}) },
    ...opts,
  }).then(async (r) => {
    const data = await r.json().catch(() => ({}));
    if (!r.ok) {
      const err = new Error(data.error || r.statusText);
      err.data = data;
      err.status = r.status;
      throw err;
    }
    return data;
  });

const state = {
  user: null,
  servers: [],
  serverId: null,
  channels: [],
  channelId: null,
  channelType: "text",
  lastMsgId: 0,
  pollAbort: null,
  members: [],
  voiceChannelId: null,
  localStream: null,
  peers: new Map(),
  lastVoiceSigId: 0,
  voicePollAbort: null,
  iceServers: [{ urls: "stun:stun.l.google.com:19302" }],
};

const $ = (sel) => document.querySelector(sel);

function showAuth(show) {
  $("#auth-screen").classList.toggle("hidden", !show);
  $("#app").classList.toggle("hidden", show);
}

function setError(el, msg) {
  if (!el) return;
  if (!msg) {
    el.hidden = true;
    el.textContent = "";
  } else {
    el.hidden = false;
    el.textContent = msg;
  }
}

async function refreshMe() {
  const data = await api("api/me.php");
  state.user = data.user;
  $("#user-chip").innerHTML = `
    <span class="member-avatar" style="background:${escapeAttr(data.user.avatar_color)}"></span>
    <span>${escapeHtml(data.user.display_name)}</span>
  `;
}

function escapeHtml(s) {
  return String(s)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

function escapeAttr(s) {
  return escapeHtml(s).replace(/'/g, "&#39;");
}

function formatTime(iso) {
  try {
    const d = new Date(iso);
    return d.toLocaleString(undefined, { hour: "2-digit", minute: "2-digit" });
  } catch {
    return "";
  }
}

function renderServers() {
  const rail = $("#server-rail");
  rail.innerHTML = "";
  for (const s of state.servers) {
    const b = document.createElement("button");
    b.type = "button";
    b.className = "server-icon" + (s.id === state.serverId ? " active" : "");
    b.textContent = s.icon_emoji || "🎮";
    b.title = s.name;
    b.addEventListener("click", () => selectServer(s.id));
    rail.appendChild(b);
  }
}

async function loadServers() {
  const data = await api("api/servers.php");
  state.servers = data.servers || [];
  if (!state.serverId && state.servers.length) {
    await selectServer(state.servers[0].id);
  } else if (state.serverId && state.servers.some((s) => s.id === state.serverId)) {
    await selectServer(state.serverId);
  } else {
    renderServers();
  }
}

async function selectServer(id) {
  state.serverId = id;
  state.channelId = null;
  state.lastMsgId = 0;
  stopTextPoll();
  stopVoice();
  const s = state.servers.find((x) => x.id === id);
  $("#server-title").textContent = s ? s.name : "Server";
  renderServers();
  const ch = await api(`api/channels.php?server_id=${id}`);
  state.channels = ch.channels || [];
  const mem = await api(`api/server_members.php?server_id=${id}`);
  state.members = mem.members || [];
  renderChannels();
  renderMembers();
  $("#messages").innerHTML = "";
  $("#channel-title").textContent = "pick-a-channel";
  setComposer(false);
}

function renderMembers() {
  const ul = $("#member-list");
  ul.innerHTML = "";
  for (const m of state.members) {
    const li = document.createElement("li");
    li.className = "member";
    li.innerHTML = `<span class="member-avatar" style="background:${escapeAttr(
      m.avatar_color
    )}"></span><span>${escapeHtml(m.display_name)}</span>`;
    ul.appendChild(li);
  }
}

function renderChannels() {
  const textUl = $("#text-channels");
  const voiceUl = $("#voice-channels");
  textUl.innerHTML = "";
  voiceUl.innerHTML = "";
  for (const c of state.channels) {
    const li = document.createElement("li");
    li.className = "channel-item" + (c.id === state.channelId ? " active" : "");
    const prefix = c.channel_type === "voice" ? "🔊" : "#";
    li.innerHTML = `<span class="prefix">${prefix}</span><span>${escapeHtml(c.name)}</span>`;
    li.addEventListener("click", () => selectChannel(c));
    (c.channel_type === "voice" ? voiceUl : textUl).appendChild(li);
  }
}

function setComposer(on) {
  $("#message-input").disabled = !on;
  $("#composer").querySelector('button[type="submit"]').disabled = !on;
}

async function selectChannel(ch) {
  stopTextPoll();
  stopVoice();

  state.channelId = ch.id;
  state.channelType = ch.channel_type;
  state.lastMsgId = 0;

  renderChannels();
  $("#channel-title").textContent = ch.name;
  $("#messages").innerHTML = "";

  if (ch.channel_type === "text") {
    $("#voice-status").textContent = "";
    setComposer(true);

    try {
      const data = await api(`api/messages.php?channel_id=${ch.id}`);

      $("#messages").innerHTML = "";

      for (const m of data.messages || []) {
        appendMessage(m);
        if (Number(m.id) > Number(state.lastMsgId)) {
          state.lastMsgId = Number(m.id);
        }
      }

      startTextPoll();
    } catch (err) {
      console.error(err);
      $("#messages").innerHTML = `<p class="msg-body" style="padding:12px;color:var(--danger)">Mesajlar yüklenemedi.</p>`;
    }
  } else {
    setComposer(false);
    $("#messages").innerHTML =
      `<p class="msg-body" style="padding:12px;color:var(--muted)">Voice channel — connect your headset. Others in this channel on the same server will mesh peer-to-peer (WebRTC). Use HTTPS in production for microphone access.</p>`;
    await joinVoiceMesh(ch.id);
  }
}

function appendMessage(m) {
  const wrap = document.createElement("article");
  wrap.className = "msg";
  wrap.dataset.id = String(m.id);

  const time = m.created_at
    ? new Date(m.created_at).toLocaleTimeString("tr-TR", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "";

  wrap.innerHTML = `
    <div class="msg-avatar">
      ${(m.display_name || m.username || "?").charAt(0).toUpperCase()}
    </div>

    <div class="msg-content">
      <div class="msg-head">
        <strong>${m.display_name || m.username || "User"}</strong>
        <span>${time}</span>
      </div>

      <div class="msg-body"></div>
    </div>
  `;

  wrap.querySelector(".msg-body").textContent = m.body;
  $("#messages").appendChild(wrap);
  $("#messages").scrollTop = $("#messages").scrollHeight;
}


function stopTextPoll() {
  if (state.pollAbort) {
    state.pollAbort.abort();
    state.pollAbort = null;
  }
}

function startTextPoll() {
  stopTextPoll();
  const ac = new AbortController();
  state.pollAbort = ac;
  const loop = async () => {
    while (!ac.signal.aborted && state.channelType === "text" && state.channelId) {
      try {
        const url = `api/poll_messages.php?channel_id=${state.channelId}&after_id=${state.lastMsgId}`;
        const data = await fetch(url, { credentials: "include", signal: ac.signal }).then((r) =>
          r.json()
        );
        for (const m of data.messages || []) {
          if (m.id > state.lastMsgId) {
            appendMessage(m);
            state.lastMsgId = m.id;
          }
        }
      } catch {
        break;
      }
    }
  };
  loop();
}

async function sendMessage(body) {
  if (!state.channelId || state.channelType !== "text") return;

  const tempMsg = {
    id: Date.now(),
    username: state.user.display_name,
    body,
    created_at: new Date().toISOString()
  };

  appendMessage(tempMsg);

  try {
    const data = await api("api/messages.php", {
      method: "POST",
      body: JSON.stringify({
        channel_id: state.channelId,
        body
      }),
    });

    const m = data.message;

    if (m && m.id > state.lastMsgId) {
      state.lastMsgId = m.id;
    }

  } catch (err) {
    console.error(err);
  }
}

function stopVoice() {
  if (state.voicePollAbort) {
    state.voicePollAbort.abort();
    state.voicePollAbort = null;
  }
  for (const pc of state.peers.values()) {
    pc.close();
  }
  state.peers.clear();
  if (state.localStream) {
    state.localStream.getTracks().forEach((t) => t.stop());
    state.localStream = null;
  }
  state.voiceChannelId = null;
  state.lastVoiceSigId = 0;
  document.querySelectorAll("audio.gm-remote").forEach((a) => a.remove());
}

async function postSignal(channelId, type, payload, toUserId) {
  await api("api/voice_signals.php", {
    method: "POST",
    body: JSON.stringify({
      channel_id: channelId,
      signal_type: type,
      payload,
      to_user_id: toUserId || null,
    }),
  });
}

function ensureRemoteAudio(uid) {
  let a = document.getElementById(`audio-remote-${uid}`);
  if (!a) {
    a = document.createElement("audio");
    a.id = `audio-remote-${uid}`;
    a.className = "gm-remote hidden";
    a.autoplay = true;
    document.body.appendChild(a);
  }
  return a;
}

async function joinVoiceMesh(channelId) {
  stopVoice();
  state.voiceChannelId = channelId;
  $("#voice-status").textContent = "Voice: connecting…";
  let stream;
  try {
    stream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
  } catch {
    $("#voice-status").textContent = "Voice: microphone blocked or unavailable";
    return;
  }
  state.localStream = stream;
  $("#voice-status").textContent = "Voice: live — mesh to squad in this channel";

  const me = state.user.id;
  const others = state.members.map((m) => m.id).filter((id) => id !== me);
  for (const remoteId of others) {
    if (me < remoteId) {
      await createOfferPeer(channelId, remoteId);
    }
  }

  const ac = new AbortController();
  state.voicePollAbort = ac;
  const pollLoop = async () => {
    while (!ac.signal.aborted && state.voiceChannelId === channelId) {
      try {
        const url = `api/voice_signals.php?channel_id=${channelId}&after_id=${state.lastVoiceSigId}`;
        const data = await fetch(url, { credentials: "include", signal: ac.signal }).then((r) =>
          r.json()
        );
        for (const s of data.signals || []) {
          state.lastVoiceSigId = Math.max(state.lastVoiceSigId, s.id);
          await applySignal(channelId, s);
        }
      } catch {
        break;
      }
      await new Promise((r) => setTimeout(r, 300));
    }
  };
  pollLoop();
}

function makePc(channelId, remoteId) {
  const pc = new RTCPeerConnection({ iceServers: state.iceServers });
  state.localStream.getTracks().forEach((t) => pc.addTrack(t, state.localStream));
  pc.ontrack = (ev) => {
    const a = ensureRemoteAudio(remoteId);
    if (ev.streams[0]) a.srcObject = ev.streams[0];
  };
  pc.onicecandidate = async (ev) => {
    if (ev.candidate) {
      await postSignal(channelId, "ice", ev.candidate.toJSON ? ev.candidate.toJSON() : ev.candidate, remoteId);
    }
  };
  return pc;
}

async function createOfferPeer(channelId, remoteId) {
  if (state.peers.has(remoteId)) return;
  const pc = makePc(channelId, remoteId);
  state.peers.set(remoteId, pc);
  const offer = await pc.createOffer();
  await pc.setLocalDescription(offer);
  await postSignal(channelId, "offer", { type: offer.type, sdp: offer.sdp }, remoteId);
}

async function applySignal(channelId, s) {
  const from = s.from_user_id;
  const me = state.user.id;
  const payload = typeof s.payload === "string" ? JSON.parse(s.payload) : s.payload;

  if (s.signal_type === "leave") {
    const pc = state.peers.get(from);
    if (pc) {
      pc.close();
      state.peers.delete(from);
    }
    document.getElementById(`audio-remote-${from}`)?.remove();
    return;
  }

  if (s.signal_type === "ice") {
    const pc = state.peers.get(from);
    if (pc && payload) {
      try {
        await pc.addIceCandidate(payload);
      } catch {
        /* ignore */
      }
    }
    return;
  }

  if (s.signal_type === "offer" && from !== me) {
    if (me < from) {
      return;
    }
    let pc = state.peers.get(from);
    if (!pc) {
      pc = makePc(channelId, from);
      state.peers.set(from, pc);
    }
    await pc.setRemoteDescription(new RTCSessionDescription(payload));
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);
    await postSignal(channelId, "answer", { type: answer.type, sdp: answer.sdp }, from);
    return;
  }

  if (s.signal_type === "answer" && from !== me) {
    const pc = state.peers.get(from);
    if (pc) {
      try {
        await pc.setRemoteDescription(new RTCSessionDescription(payload));
      } catch {
        /* ignore */
      }
    }
  }
}

window.addEventListener("beforeunload", () => {
  stopVoice();
  stopTextPoll();
});

/* Auth & boot */
document.querySelectorAll(".tab").forEach((t) => {
  t.addEventListener("click", () => {
    document.querySelectorAll(".tab").forEach((x) => x.classList.remove("active"));
    t.classList.add("active");
    const tab = t.dataset.tab;
    $("#form-login").classList.toggle("hidden", tab !== "login");
    $("#form-register").classList.toggle("hidden", tab !== "register");
  });
});

$("#form-login").addEventListener("submit", async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  setError($("#login-error"), "");
  try {
    await api("api/login.php", {
      method: "POST",
      body: JSON.stringify({
        username: String(fd.get("username") || "").trim(),
        password: String(fd.get("password") || ""),
      }),
    });
    await bootSession();
  } catch (err) {
    setError($("#login-error"), err.data?.error || err.message);
  }
});

$("#form-register").addEventListener("submit", async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  setError($("#register-error"), "");
  try {
    await api("api/register.php", {
      method: "POST",
      body: JSON.stringify({
        username: String(fd.get("username") || "").trim(),
        password: String(fd.get("password") || ""),
        display_name: String(fd.get("display_name") || "").trim(),
      }),
    });
    await bootSession();
  } catch (err) {
    setError($("#register-error"), err.data?.error || err.message);
  }
});

$("#btn-logout").addEventListener("click", async () => {
  await api("api/logout.php", { method: "POST", body: "{}" });
  showAuth(true);
});

$("#composer").addEventListener("submit", async (e) => {
  e.preventDefault();
  const input = $("#message-input");
  const v = String(input.value || "").trim();
  if (!v) return;
  input.value = "";
  try {
    await sendMessage(v);
  } catch {
    input.value = v;
  }
});

$("#btn-join-server").addEventListener("click", () => $("#dlg-join").showModal());
$("#dlg-join-cancel").addEventListener("click", () => $("#dlg-join").close());
$("#form-join").addEventListener("submit", async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  const slug = String(fd.get("slug") || "")
    .trim()
    .toLowerCase();
  try {
    await api("api/server_join.php", { method: "POST", body: JSON.stringify({ slug }) });
    $("#dlg-join").close();
    await loadServers();
    const joined = state.servers.find((s) => s.slug === slug);
    if (joined) await selectServer(joined.id);
  } catch (err) {
    alert(err.data?.error || err.message);
  }
});

$("#fab-create-server").addEventListener("click", () => $("#dlg-create").showModal());
$("#dlg-create-cancel").addEventListener("click", () => $("#dlg-create").close());
$("#form-create").addEventListener("submit", async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  try {
    await api("api/servers.php", {
      method: "POST",
      body: JSON.stringify({
        name: String(fd.get("name") || "").trim(),
        icon_emoji: String(fd.get("icon_emoji") || "").trim() || "🎮",
      }),
    });
    $("#dlg-create").close();
    await loadServers();
  } catch (err) {
    alert(err.data?.error || err.message);
  }
});

async function bootSession() {
  await refreshMe();
  showAuth(false);
  await loadServers();
  renderServers();
}

(async () => {
  try {
    await api("api/me.php");
    await bootSession();
  } catch {
    showAuth(true);
  }
})();
