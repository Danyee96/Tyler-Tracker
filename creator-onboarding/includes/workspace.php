<?php

/** The workspace owns authentication. Onboarding stores only staff IDs and display names. */
function workspace_staff(?int $id = null): array
{
    static $pdo = null;
    if ($pdo === null) {
        $config = $GLOBALS['workspace_db'];
        $sqlite = ($config['driver'] ?? 'mysql') === 'sqlite';
        $dsn = $sqlite
            ? 'sqlite:' . $config['sqlite_path']
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config['host'], (int)($config['port'] ?? 3306), $config['name']);
        $pdo = new PDO($dsn, $sqlite ? null : $config['user'], $sqlite ? null : $config['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    $query = $pdo->prepare("SELECT id, name, role FROM users
        WHERE is_active = 1 AND role IN ('superadmin', 'admin')" . ($id === null ? '' : ' AND id = ?'));
    $query->execute($id === null ? [] : [$id]);
    return $query->fetchAll();
}

function onboarding_file(string $path): string
{
    if (!str_starts_with($path, 'storage/uploads/') || preg_match('~(?:^|/)\.\.(?:/|$)~', $path)) {
        throw new InvalidArgumentException('Invalid upload path.');
    }
    return ONBOARDING_STORAGE . substr($path, strlen('storage'));
}

function prepare_onboarding(): void
{
    $ready = ONBOARDING_STORAGE . '/.initialized';
    if (is_file($ready)) return;

    umask(0077);
    if (!is_dir(ONBOARDING_STORAGE) && !mkdir(ONBOARDING_STORAGE, 0700, true) && !is_dir(ONBOARDING_STORAGE)) {
        throw new RuntimeException('Onboarding storage could not be created.');
    }
    $root = realpath(ONBOARDING_STORAGE);
    $web = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(APP_ROOT));
    if (!$root || ($web && ($root === $web || str_starts_with($root, $web . DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Onboarding requires private storage outside the document root.');
    }
    $lock = fopen(ONBOARDING_STORAGE . '/.install-lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Onboarding setup could not acquire its lock.');
    }
    try {
        clearstatcache();
        if (!is_file($ready)) {
            db()->beginTransaction();
            try {
                install_schema();
                db()->commit();
            } catch (Throwable $exception) {
                db()->rollBack();
                throw $exception;
            }
            if (!touch($ready)) throw new RuntimeException('Onboarding setup could not be recorded.');
        }
    } finally {
        fclose($lock);
    }
}

function save_workspace_staff(array $staff): void
{
    $role = $staff['role'] === 'superadmin' ? 'owner' : 'manager';
    q("INSERT INTO users (id, name, email, password_hash, role, active, created_at)
       VALUES (?, ?, ?, '!', ?, 1, ?)
       ON CONFLICT(id) DO UPDATE SET name = excluded.name, role = excluded.role, active = 1
       WHERE name <> excluded.name OR role <> excluded.role OR active <> 1",
        [$staff['id'], $staff['name'], 'workspace-' . $staff['id'] . '@onboarding.invalid', $role, now()]);
}

function sync_workspace_staff(): void
{
    $staff = workspace_staff();
    db()->beginTransaction();
    try {
        $ids = array_column($staff, 'id');
        $filter = $ids ? ' AND id NOT IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : '';
        q('UPDATE users SET active = 0 WHERE active = 1' . $filter, $ids);
        foreach ($staff as $member) save_workspace_staff($member);
        db()->commit();
    } catch (Throwable $exception) {
        db()->rollBack();
        throw $exception;
    }
}
