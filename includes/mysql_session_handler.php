<?php
declare(strict_types=1);

final class MySqlSessionHandler implements SessionHandlerInterface
{
    private ?string $lockName = null;

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lockName === null) return true;

        try {
            $statement = db()->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$this->lockName]);
            $this->lockName = null;
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function read(string $id): string|false
    {
        $this->lockName = 'ischool_session_' . substr(hash('sha256', $id), 0, 48);
        $lock = db()->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$this->lockName]);
        if ((int)$lock->fetchColumn() !== 1) {
            $this->lockName = null;
            throw new RuntimeException('Could not acquire the account session lock.');
        }

        $statement = db()->prepare(
            'SELECT session_data FROM app_sessions WHERE session_id = ? AND last_activity >= ? LIMIT 1'
        );
        $statement->execute([$id, time() - (int)ini_get('session.gc_maxlifetime')]);
        $data = $statement->fetchColumn();
        return $data === false ? '' : (string)$data;
    }

    public function write(string $id, string $data): bool
    {
        $statement = db()->prepare(
            'INSERT INTO app_sessions (session_id, session_data, last_activity) VALUES (?, ?, ?) '
            . 'ON DUPLICATE KEY UPDATE session_data = VALUES(session_data), last_activity = VALUES(last_activity)'
        );
        return $statement->execute([$id, $data, time()]);
    }

    public function destroy(string $id): bool
    {
        $statement = db()->prepare('DELETE FROM app_sessions WHERE session_id = ?');
        return $statement->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = db()->prepare('DELETE FROM app_sessions WHERE last_activity < ?');
        if (!$statement->execute([time() - $max_lifetime])) return false;
        return $statement->rowCount();
    }
}
