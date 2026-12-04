-- The three queries the application actually runs (see TaskController / AdminController).
-- Replace the literals with your own ids to try them. EXPLAIN notes: docs/DATABASE.md

-- Q1. A user's tasks, optionally filtered by status, newest first, paginated.
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.due_date,
       t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email
FROM tasks t
JOIN users u ON u.id = t.user_id
WHERE t.status = 'todo' AND t.user_id = 42
ORDER BY t.id DESC
LIMIT 10 OFFSET 0;
-- companion count for pagination metadata
SELECT COUNT(*) FROM tasks t WHERE t.status = 'todo' AND t.user_id = 42;

-- Q2. Admin: all tasks with owner info, optionally filtered by status.
SELECT t.id, t.user_id, t.title, t.status, t.priority, t.due_date,
       u.name AS owner_name, u.email AS owner_email
FROM tasks t
JOIN users u ON u.id = t.user_id
WHERE t.status = 'in-progress'
ORDER BY t.id DESC
LIMIT 10 OFFSET 0;

-- Q3. Admin dashboard: task counts per user (users with zero tasks included).
SELECT u.id, u.name, u.email,
       COUNT(t.id)                                AS total,
       COALESCE(SUM(t.status = 'todo'), 0)        AS todo,
       COALESCE(SUM(t.status = 'in-progress'), 0) AS in_progress,
       COALESCE(SUM(t.status = 'done'), 0)        AS done
FROM users u
LEFT JOIN tasks t ON t.user_id = u.id
GROUP BY u.id, u.name, u.email
ORDER BY total DESC, u.id;

-- EXPLAIN versions
EXPLAIN SELECT t.id, t.title, u.name FROM tasks t JOIN users u ON u.id = t.user_id
        WHERE t.status = 'todo' AND t.user_id = 42 ORDER BY t.id DESC LIMIT 10;
EXPLAIN SELECT t.id, t.title, u.name FROM tasks t JOIN users u ON u.id = t.user_id
        WHERE t.status = 'in-progress' ORDER BY t.id DESC LIMIT 10;
EXPLAIN SELECT u.id, COUNT(t.id), SUM(t.status='todo') FROM users u
        LEFT JOIN tasks t ON t.user_id = u.id GROUP BY u.id, u.name, u.email;
