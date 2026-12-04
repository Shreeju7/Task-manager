<?php
declare(strict_types=1);
namespace App\Controllers;

use App\{Auth, Db, Http};

final class AdminController
{
    /** GET /api/users — owner picker for admins. */
    public static function users(): never
    {
        Auth::admin();
        $rows = Db::pdo()->query('SELECT u.id, u.name, u.email, r.name AS role, u.created_at
                                  FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.name, u.id')->fetchAll();
        foreach ($rows as &$r) $r['id'] = (int) $r['id'];
        Http::json(['data' => $rows]);
    }

    /** GET /api/admin/stats — task counts per user (Q3 in database/queries.sql). */
    public static function stats(): never
    {
        Auth::admin();
        $rows = Db::pdo()->query("SELECT u.id, u.name, u.email,
                                         COUNT(t.id) AS total,
                                         COALESCE(SUM(t.status = 'todo'), 0)        AS todo,
                                         COALESCE(SUM(t.status = 'in-progress'), 0) AS in_progress,
                                         COALESCE(SUM(t.status = 'done'), 0)        AS done
                                  FROM users u LEFT JOIN tasks t ON t.user_id = u.id
                                  GROUP BY u.id, u.name, u.email
                                  ORDER BY total DESC, u.id")->fetchAll();
        foreach ($rows as &$r) foreach (['id', 'total', 'todo', 'in_progress', 'done'] as $k) $r[$k] = (int) $r[$k];
        Http::json(['data' => $rows]);
    }

    /** GET /api/admin/audit-logs — latest 100 admin actions. */
    public static function auditLogs(): never
    {
        Auth::admin();
        $rows = Db::pdo()->query('SELECT a.id, a.actor_id, u.name AS actor_name, a.action, a.entity_type, a.entity_id,
                                         a.details, a.ip_address, a.created_at
                                  FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id
                                  ORDER BY a.id DESC LIMIT 100')->fetchAll();
        foreach ($rows as &$r) $r['details'] = json_decode((string) $r['details'], true);
        Http::json(['data' => $rows]);
    }
}
