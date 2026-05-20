-- Optional seed (safe to run multiple times)
-- Default password for seeded users: password

INSERT INTO users (username, password_hash, display_name, avatar_color)
SELECT 'gamer1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Gamer One', '#5865F2'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'gamer1');

INSERT INTO servers (owner_id, name, slug, icon_emoji)
SELECT u.id, 'Demo Guild', 'demo-guild', '🎮' FROM users u WHERE u.username = 'gamer1'
AND NOT EXISTS (SELECT 1 FROM servers WHERE slug = 'demo-guild');

INSERT INTO server_members (server_id, user_id, role)
SELECT s.id, u.id, 'owner' FROM servers s CROSS JOIN users u
WHERE s.slug = 'demo-guild' AND u.username = 'gamer1'
AND NOT EXISTS (
  SELECT 1 FROM server_members sm WHERE sm.server_id = s.id AND sm.user_id = u.id
);

INSERT INTO channels (server_id, name, channel_type, sort_order)
SELECT s.id, 'general', 'text', 1 FROM servers s WHERE s.slug = 'demo-guild'
AND NOT EXISTS (SELECT 1 FROM channels c WHERE c.server_id = s.id AND c.name = 'general');

INSERT INTO channels (server_id, name, channel_type, sort_order)
SELECT s.id, 'Voice Lounge', 'voice', 2 FROM servers s WHERE s.slug = 'demo-guild'
AND NOT EXISTS (SELECT 1 FROM channels c WHERE c.server_id = s.id AND c.name = 'Voice Lounge');
