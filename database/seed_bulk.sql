-- Optional: 200 users + 100,000 tasks so EXPLAIN reflects realistic row counts.
-- These users cannot log in (invalid hash). Run after schema.sql.
USE task_manager;
SET SESSION cte_max_recursion_depth = 100000;

INSERT INTO users (name, email, password_hash, role_id)
WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 200)
SELECT CONCAT('Load User ', i), CONCAT('load', i, '@example.test'), '!', 2 FROM n;

INSERT INTO tasks (user_id, title, status, priority, due_date)
WITH RECURSIVE n AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM n WHERE i < 100000)
SELECT (SELECT MIN(id) FROM users WHERE email LIKE 'load%') + (i % 200),
       CONCAT('Task ', i),
       ELT(1 + (i % 3), 'todo', 'in-progress', 'done'),
       ELT(1 + (i % 3), 'low', 'medium', 'high'),
       DATE_ADD(CURDATE(), INTERVAL (i % 90) DAY)
FROM n;

ANALYZE TABLE users, tasks;
