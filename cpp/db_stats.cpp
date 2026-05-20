/**
 * GamerMessage — optional C++ / MySQL utility
 *
 * Connects to the same database as the PHP app and prints row counts.
 * Build (example, paths vary by install):
 *
 *   g++ -std=c++17 -o db_stats db_stats.cpp -lmysqlclient
 *
 * On Windows with MySQL Server / Connector C installed, add /I and /LIB paths
 * for mysql.h and libmysql.lib (see MySQL Connector/C documentation).
 */

#ifdef _WIN32
#ifndef NOMINMAX
#define NOMINMAX
#endif
#include <winsock2.h>
#include <windows.h>
#endif

#include <mysql.h>

#include <cstdio>
#include <cstdlib>
#include <cstring>
#include <string>

static void fail(MYSQL *mysql, const char *ctx)
{
    std::fprintf(stderr, "[db_stats] %s: %s\n", ctx, mysql_error(mysql));
    std::exit(1);
}

int main(int argc, char **argv)
{
#ifdef _WIN32
    // mysql_real_connect may need winsock init on some builds
    WSADATA wsa;
    if (WSAStartup(MAKEWORD(2, 2), &wsa) != 0) {
        std::fprintf(stderr, "WSAStartup failed\n");
        return 1;
    }
#endif

    const char *host = std::getenv("GM_DB_HOST") ? std::getenv("GM_DB_HOST") : "127.0.0.1";
    const char *user = std::getenv("GM_DB_USER") ? std::getenv("GM_DB_USER") : "root";
    const char *pass = std::getenv("GM_DB_PASS") ? std::getenv("GM_DB_PASS") : "";
    const char *db = std::getenv("GM_DB_NAME") ? std::getenv("GM_DB_NAME") : "gamer_message";
    unsigned int port = 3306;
    if (std::getenv("GM_DB_PORT")) {
        port = static_cast<unsigned int>(std::atoi(std::getenv("GM_DB_PORT")));
    }

    MYSQL *mysql = mysql_init(nullptr);
    if (!mysql) {
        std::fprintf(stderr, "mysql_init failed\n");
        return 1;
    }

    if (!mysql_real_connect(mysql, host, user, pass, db, port, nullptr, 0)) {
        fail(mysql, "mysql_real_connect");
    }

    std::printf("GamerMessage DB stats (%s@%s/%s)\n", user, host, db);

    const char *tables[] = {"users", "servers", "channels", "messages", "voice_signals"};
    for (const char *t : tables) {
        std::string sql = "SELECT COUNT(*) AS c FROM `";
        sql += t;
        sql += "`";
        if (mysql_query(mysql, sql.c_str()) != 0) {
            fail(mysql, "mysql_query");
        }
        MYSQL_RES *res = mysql_store_result(mysql);
        if (!res) {
            fail(mysql, "mysql_store_result");
        }
        MYSQL_ROW row = mysql_fetch_row(res);
        if (row && row[0]) {
            std::printf("  %-14s %s rows\n", t, row[0]);
        }
        mysql_free_result(res);
    }

    mysql_close(mysql);
#ifdef _WIN32
    WSACleanup();
#endif
    return 0;
}
