<?php
// This file is part of eportal-mock-mexcbt.
//
// eportal-mock-mexcbt is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-mock-mexcbt is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-mock-mexcbt.  If not, see <http://www.gnu.org/licenses/>.

/**
 * SQLite store: logins, replay keys, launches, attempts, statements, tokens, JWKS cache.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

use PDO;

/**
 * Thin PDO wrapper over var/mock.sqlite.
 */
final class Store {
    /** @var PDO Connection. */
    private PDO $pdo;

    /**
     * Constructor.
     *
     * @param string $dsn PDO DSN, e.g. `sqlite:/path/var/mock.sqlite` or `sqlite::memory:`.
     */
    public function __construct(string $dsn) {
        $this->pdo = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        if (!str_contains($dsn, ':memory:')) {
            $this->pdo->exec('PRAGMA journal_mode = WAL');
        }
        $this->migrate();
    }

    /**
     * Opens the store in a directory, creating it.
     *
     * @param string $vardir State directory.
     * @return self
     */
    public static function open(string $vardir): self {
        if (!is_dir($vardir) && !mkdir($vardir, 0775, true) && !is_dir($vardir)) {
            throw new \RuntimeException('Cannot create state directory ' . $vardir);
        }
        return new self('sqlite:' . $vardir . '/mock.sqlite');
    }

    /**
     * Creates the schema when missing.
     */
    private function migrate(): void {
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS logins (
    state TEXT PRIMARY KEY,
    nonce TEXT NOT NULL,
    iss TEXT NOT NULL DEFAULT '',
    login_hint TEXT NOT NULL DEFAULT '',
    lti_message_hint TEXT,
    deployment_id TEXT,
    target_link_uri TEXT NOT NULL DEFAULT '',
    client_id TEXT,
    created_at INTEGER NOT NULL,
    used INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS replay (
    rkey TEXT PRIMARY KEY,
    expires_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS launches (
    id TEXT PRIMARY KEY,
    kind TEXT NOT NULL,
    message_type TEXT,
    claims TEXT NOT NULL,
    report TEXT NOT NULL,
    ok INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    launch_id TEXT NOT NULL,
    sub TEXT NOT NULL,
    delivery_id TEXT NOT NULL,
    score REAL NOT NULL,
    score_max REAL NOT NULL,
    answers TEXT NOT NULL,
    ags_status TEXT NOT NULL DEFAULT '',
    ags_detail TEXT NOT NULL DEFAULT '',
    created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS statements (
    seq INTEGER PRIMARY KEY AUTOINCREMENT,
    id TEXT NOT NULL UNIQUE,
    sub TEXT NOT NULL DEFAULT '',
    delivery_id TEXT NOT NULL DEFAULT '',
    verb TEXT NOT NULL DEFAULT '',
    stored_ms INTEGER NOT NULL,
    body TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS statements_stored ON statements (stored_ms, seq);
CREATE TABLE IF NOT EXISTS tokens (
    token TEXT PRIMARY KEY,
    scope TEXT NOT NULL,
    expires_at INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS jwks_cache (
    url TEXT PRIMARY KEY,
    body TEXT NOT NULL,
    fetched_at INTEGER NOT NULL
);
SQL);
    }

    /**
     * Runs a statement and returns it.
     *
     * @param string $sql SQL.
     * @param array<int|string,mixed> $params Parameters.
     * @return \PDOStatement
     */
    public function run(string $sql, array $params = []): \PDOStatement {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /**
     * Fetches one row.
     *
     * @param string $sql SQL.
     * @param array<int|string,mixed> $params Parameters.
     * @return array<string,mixed>|null
     */
    public function one(string $sql, array $params = []): ?array {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Fetches all rows.
     *
     * @param string $sql SQL.
     * @param array<int|string,mixed> $params Parameters.
     * @return array<int,array<string,mixed>>
     */
    public function all(string $sql, array $params = []): array {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * Last insert id.
     *
     * @return int
     */
    public function last_id(): int {
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Records a single-use key (nonce, jti). Returns false when it was already used and unexpired.
     *
     * @param string $key Namespaced key, e.g. `nonce:abc`, `jti:xyz`.
     * @param int $expiresat Unix time after which the key may be reused.
     * @param int $now Current unix time.
     * @return bool True when the key was fresh.
     */
    public function use_once(string $key, int $expiresat, int $now): bool {
        $this->run('DELETE FROM replay WHERE expires_at < ?', [$now]);
        $existing = $this->one('SELECT rkey FROM replay WHERE rkey = ?', [$key]);
        if ($existing !== null) {
            return false;
        }
        $this->run('INSERT INTO replay (rkey, expires_at) VALUES (?, ?)', [$key, $expiresat]);
        return true;
    }

    /**
     * Inserts a statement (or ignores a duplicate id).
     *
     * @param array<string,mixed> $statement Statement as decoded JSON.
     * @param int $storedms Stored time (ms); statements are visible to the API from this time.
     * @return bool True when inserted.
     */
    public function add_statement(array $statement, int $storedms): bool {
        $id = (string) ($statement['id'] ?? '');
        if ($id === '') {
            $id = Util::uuid4();
            $statement['id'] = $id;
        }
        $sub = (string) ($statement['actor']['account']['name'] ?? '');
        $delivery = (string) ($statement['context']['extensions']['https://mexcbt.mext.go.jp/deliveryId'] ?? '');
        $verb = (string) ($statement['verb']['id'] ?? '');
        $st = $this->run('INSERT OR IGNORE INTO statements (id, sub, delivery_id, verb, stored_ms, body)
                          VALUES (?, ?, ?, ?, ?, ?)', [$id, $sub, $delivery, $verb, $storedms, Util::json($statement)]);
        return $st->rowCount() > 0;
    }

    /**
     * Row counts per table for /_mock/status.
     *
     * @return array<string,int>
     */
    public function counts(): array {
        $out = [];
        foreach (['logins', 'launches', 'attempts', 'statements', 'tokens', 'replay'] as $table) {
            $out[$table] = (int) $this->one("SELECT COUNT(*) AS n FROM {$table}")['n'];
        }
        return $out;
    }

    /**
     * Deletes all state (keeps the schema and the tool key file).
     */
    public function reset(): void {
        foreach (['logins', 'replay', 'launches', 'attempts', 'statements', 'tokens', 'jwks_cache'] as $table) {
            $this->pdo->exec("DELETE FROM {$table}");
        }
        $this->pdo->exec("DELETE FROM sqlite_sequence");
    }
}
