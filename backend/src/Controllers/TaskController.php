<?php
declare(strict_types=1);
namespace App\Controllers;

use App\{ApiException, Audit, Auth, Db, Http};
use PDO;

final class TaskController
{
    private const STATUSES = ['todo', 'in-progress', 'done'];
    private const PRIORITIES = ['low', 'medium', 'high'];
    private const SELECT = 'SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.due_date,
                                   t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email
                            FROM tasks t JOIN users u ON u.id = t.user_id';

    /** GET /api/tasks?status=&page=&per_page=&owner_id=(admin only) */
    public static function index(): never
    {
        $me = Auth::user();
        $isAdmin = $me['role'] === 'admin';
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 10)));

        $where = [];
        $params = [];
        $status = $_GET['status'] ?? '';
        if ($status !== '') {
            if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
                throw new ApiException(422, 'Validation failed', ['status' => 'Must be one of: ' . implode(', ', self::STATUSES)]);
            }
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        if (!$isAdmin) {                                   // users are always scoped to themselves
            $where[] = 't.user_id = :uid';
            $params[':uid'] = $me['id'];
        } elseif (!empty($_GET['owner_id'])) {
            $where[] = 't.user_id = :uid';
            $params[':uid'] = (int) $_GET['owner_id'];
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $pdo = Db::pdo();
        $count = $pdo->prepare("SELECT COUNT(*) FROM tasks t $w");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $st = $pdo->prepare(self::SELECT . " $w ORDER BY t.id DESC LIMIT :lim OFFSET :off");
        foreach ($params as $k => $v) $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $st->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $st->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
        $st->execute();

        Http::json([
            'data' => array_map([self::class, 'shape'], $st->fetchAll()),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total,
                       'total_pages' => max(1, (int) ceil($total / $perPage))],
        ]);
    }

    public static function show(string $id): never
    {
        Http::json(['data' => self::shape(self::findAuthorized((int) $id, Auth::user()))]);
    }

    public static function create(): never
    {
        $me = Auth::user();
        $isAdmin = $me['role'] === 'admin';
        [$d] = self::validate(Http::body(), false, $isAdmin);
        $owner = $isAdmin && isset($d['user_id']) ? $d['user_id'] : $me['id'];

        $pdo = Db::pdo();
        $pdo->prepare('INSERT INTO tasks (user_id, title, description, status, priority, due_date) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$owner, $d['title'], $d['description'] ?? null, $d['status'], $d['priority'], $d['due_date'] ?? null]);
        $id = (int) $pdo->lastInsertId();
        if ($isAdmin) Audit::log($me['id'], 'task.create', 'task', $id, ['owner_id' => $owner, 'title' => $d['title']]);

        header("Location: /api/tasks/$id");
        Http::json(['data' => self::shape(self::fetch($id))], 201);
    }

    /** PUT and PATCH: only the supplied fields change. */
    public static function update(string $id): never
    {
        $me = Auth::user();
        $isAdmin = $me['role'] === 'admin';
        $task = self::findAuthorized((int) $id, $me);
        [$d] = self::validate(Http::body(), true, $isAdmin);
        if (!$d) throw new ApiException(422, 'Validation failed', ['_' => 'Provide at least one field to update']);

        // Column names come from the validator's fixed key set, never from the request.
        $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($d)));
        $stmt = Db::pdo()->prepare("UPDATE tasks SET $sets WHERE id = :id");
        $stmt->execute($d + ['id' => $task['id']]);

        if ($isAdmin) Audit::log($me['id'], 'task.update', 'task', (int) $task['id'], ['owner_id' => (int) $task['user_id'], 'changes' => $d]);
        Http::json(['data' => self::shape(self::fetch((int) $task['id']))]);
    }

    public static function destroy(string $id): never
    {
        $me = Auth::user();
        $task = self::findAuthorized((int) $id, $me);
        Db::pdo()->prepare('DELETE FROM tasks WHERE id = ?')->execute([$task['id']]);
        if ($me['role'] === 'admin') Audit::log($me['id'], 'task.delete', 'task', (int) $task['id'], ['owner_id' => (int) $task['user_id'], 'title' => $task['title']]);
        Http::noContent();
    }

    // ---- helpers ---------------------------------------------------------

    private static function fetch(int $id): ?array
    {
        $st = Db::pdo()->prepare(self::SELECT . ' WHERE t.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** 404 if missing, 403 if the task belongs to someone else and the caller is not an admin. */
    private static function findAuthorized(int $id, array $me): array
    {
        $task = self::fetch($id);
        if (!$task) throw new ApiException(404, 'Task not found');
        if ($me['role'] !== 'admin' && (int) $task['user_id'] !== $me['id']) throw new ApiException(403, 'You do not have access to this task');
        return $task;
    }

    private static function shape(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['user_id'] = (int) $r['user_id'];
        return $r;
    }

    /** @return array{0: array, 1: array} [clean fields, errors]; throws 422 when there are errors */
    private static function validate(array $in, bool $partial, bool $isAdmin): array
    {
        $d = [];
        $e = [];

        if (!$partial || array_key_exists('title', $in)) {
            $t = $in['title'] ?? null;
            if (!is_string($t) || trim($t) === '') $e['title'] = 'Title is required';
            elseif (mb_strlen(trim($t)) > 150) $e['title'] = 'Title must be 150 characters or fewer';
            else $d['title'] = trim($t);
        }
        if (array_key_exists('description', $in)) {
            $v = $in['description'];
            if ($v === null || $v === '') $d['description'] = null;
            elseif (!is_string($v) || mb_strlen($v) > 5000) $e['description'] = 'Description must be text of 5000 characters or fewer';
            else $d['description'] = $v;
        }
        foreach (['status' => [self::STATUSES, 'todo'], 'priority' => [self::PRIORITIES, 'medium']] as $field => [$allowed, $default]) {
            if (array_key_exists($field, $in)) {
                if (!is_string($in[$field]) || !in_array($in[$field], $allowed, true)) $e[$field] = 'Must be one of: ' . implode(', ', $allowed);
                else $d[$field] = $in[$field];
            } elseif (!$partial) {
                $d[$field] = $default;
            }
        }
        if (array_key_exists('due_date', $in)) {
            $v = $in['due_date'];
            if ($v === null || $v === '') $d['due_date'] = null;
            else {
                $dt = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;
                if (!$dt || $dt->format('Y-m-d') !== $v) $e['due_date'] = 'Use a valid date in YYYY-MM-DD format';
                else $d['due_date'] = $v;
            }
        }
        if (array_key_exists('user_id', $in)) {
            if (!$isAdmin) throw new ApiException(403, 'Only admins can assign a task to another user');
            $uid = filter_var($in['user_id'], FILTER_VALIDATE_INT);
            $exists = false;
            if ($uid !== false && $uid > 0) {
                $st = Db::pdo()->prepare('SELECT 1 FROM users WHERE id = ?');
                $st->execute([$uid]);
                $exists = (bool) $st->fetchColumn();
            }
            if (!$exists) $e['user_id'] = 'Owner does not exist';
            else $d['user_id'] = $uid;
        }

        if ($e) throw new ApiException(422, 'Validation failed', $e);
        return [$d, $e];
    }
}
