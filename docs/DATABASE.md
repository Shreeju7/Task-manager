# Database design and query optimisation

Schema: [`database/schema.sql`](../database/schema.sql) · Queries: [`database/queries.sql`](../database/queries.sql) · Bulk data: [`database/seed_bulk.sql`](../database/seed_bulk.sql)

> **Honesty note.** The EXPLAIN blocks below show the plan MySQL 8.0 is expected to choose for this schema
> (shape and key choices), written from the schema and MySQL's documented behaviour. They were **not captured
> from a live server** in the environment this was built in. To reproduce real numbers:
> `mysql < database/schema.sql && mysql < database/seed_bulk.sql`, then run the `EXPLAIN` statements at the bottom of
> `queries.sql` (use `EXPLAIN ANALYZE` on 8.0.18+ to see actual timings and row counts). Row counts and `filtered`
> values will differ slightly.

## Schema

```
roles (id PK, name UNIQUE)
  └─< users (id PK, email UNIQUE, password_hash, role_id FK→roles RESTRICT)
        ├─< tasks (id PK, user_id FK→users CASCADE, title, description, status ENUM, priority ENUM, due_date)
        ├─< refresh_tokens (id PK, user_id FK CASCADE, token_hash UNIQUE, expires_at, revoked_at)
        └─< audit_logs (id PK, actor_id FK→users SET NULL, action, entity_type, entity_id, details JSON)
```

| Decision | Reason |
|---|---|
| `roles` as a table, `users.role_id` FK | Roles are data, not code: adding "manager" is an INSERT, and the FK stops typos like `'amdin'`. |
| `ON DELETE CASCADE` tasks→users | Deleting an account removes its tasks; no orphans. |
| `ON DELETE RESTRICT` users→roles | A role in use cannot be deleted. |
| `ON DELETE SET NULL` audit_logs→users | The audit trail must outlive the admin account. |
| `ENUM` for status/priority | 1-byte storage and the DB rejects invalid values even if the API is bypassed. Trade-off: adding a value needs `ALTER TABLE` (fine for a fixed workflow). |
| `UNIQUE(email)` | Integrity enforced by the DB, so concurrent registrations cannot create duplicates; the API maps error 23000 to HTTP 409. |
| `CHECK (title not blank)` | Last line of defence behind server validation (enforced on MySQL ≥ 8.0.16). |
| Refresh tokens stored as SHA-256 | A leaked database does not leak usable sessions (random 256-bit tokens, so a fast hash is sufficient). |
| Registration inserts `role_id` via subselect on `roles.name = 'user'` | Clients can never choose their own role. |

## Indexes on `tasks`

| Index | Serves |
|---|---|
| `PRIMARY (id)` | Lookup by id; "newest first" ordering (`ORDER BY id DESC`; ids grow with creation time). |
| `idx_tasks_user_status (user_id, status)` | `WHERE user_id = ?`, `WHERE user_id = ? AND status = ?`, FK checks, per-user aggregate counts (covering). |
| `idx_tasks_status (status)` | Admin view filtered by status across all users. |

Why this works with so few indexes: **InnoDB appends the primary key to every secondary index**, so
`(user_id, status)` is physically `(user_id, status, id)` and `(status)` is `(status, id)`. An equality filter followed by
`ORDER BY id DESC` can therefore be read straight off the index in reverse with no sort.

Deliberately **not** indexed:
- `due_date`, `priority`: the app never filters or sorts on them. Every extra index slows INSERT/UPDATE and costs disk. Add `(user_id, due_date)` if a "due soon" view is built.
- `created_at`: ordering is by `id`, which is equivalent and already indexed.
- `idx_tasks_status` has low cardinality (3 values), so it is useless for a big unbounded read, but it is useful here
  because the query is `ORDER BY id DESC LIMIT n`: MySQL walks the `(status, id)` entries backwards and stops after `n` matches.

## Queries and plans

### Q1. A user's tasks by status (paginated)

```sql
SELECT t.*, u.name AS owner_name, u.email AS owner_email
FROM tasks t JOIN users u ON u.id = t.user_id
WHERE t.status = 'todo' AND t.user_id = 42
ORDER BY t.id DESC LIMIT 10 OFFSET 0;
```
Expected plan:
```
id | table | type   | possible_keys                          | key                   | ref         | rows | Extra
1  | t     | ref    | idx_tasks_user_status,idx_tasks_status | idx_tasks_user_status | const,const | ~170 | Backward index scan
1  | u     | eq_ref | PRIMARY                                | PRIMARY               | t.user_id   | 1    | NULL
```
- Optimizer uses the composite index with **both** equality columns (`const,const`), so only that user's `todo` rows are touched.
- **No `Using filesort`**: rows come out of the index already ordered by the implicit trailing `id`; `LIMIT 10` stops after 10 entries.
- The join to `users` is a single primary-key probe per returned row (≤ 10).
- Without the index this is a full scan of `tasks` plus a filesort (O(table size) per page view).

The pagination count (`SELECT COUNT(*) ... WHERE user_id=? AND status=?`) is a range count over the same index: `Using index` (covering).

### Q2. Admin: all tasks with owner info

```sql
... FROM tasks t JOIN users u ON u.id = t.user_id
WHERE t.status = 'in-progress' ORDER BY t.id DESC LIMIT 10;
```
Expected plan:
```
1 | t | ref    | idx_tasks_status,... | idx_tasks_status | const     | ~33000 (of 100k) | Backward index scan
1 | u | eq_ref | PRIMARY              | PRIMARY          | t.user_id | 1                | NULL
```
`rows` is the optimizer's estimate for matching rows, not rows read: the backward scan stops after 10. With no status filter the plan
becomes a backward scan of the `PRIMARY` key, also with no sort. **Tuning note:** `OFFSET` pagination reads and discards `offset`
rows, so page 5000 is slower than page 1. For deep paging on very large tables switch to keyset pagination (`WHERE t.id < :last_id ... LIMIT 10`);
omitted here because task lists are small per page and the UI offers prev/next only.

### Q3. Task counts per user

```sql
SELECT u.id, u.name, u.email, COUNT(t.id) AS total,
       SUM(t.status='todo') ..., SUM(t.status='in-progress') ..., SUM(t.status='done') ...
FROM users u LEFT JOIN tasks t ON t.user_id = u.id
GROUP BY u.id, u.name, u.email ORDER BY total DESC, u.id;
```
Expected plan:
```
1 | u | index | NULL | idx_users_role        | NULL      | ~200 | Using index; Using temporary; Using filesort
1 | t | ref   | idx_tasks_user_status | idx_tasks_user_status | u.id | ~500 | Using index
```
- The `tasks` side is **covering** (`Using index`): `user_id`, `status` and the implicit `id` all live in `idx_tasks_user_status`, so MySQL never reads table rows.
- One pass computes all four counts (conditional aggregation) instead of four queries or four joins.
- `LEFT JOIN` keeps users with zero tasks. The temporary table / filesort is over the number of **users**, not tasks, and is accepted because it sorts by a computed aggregate.
- If the user table grows to millions, cache this (it feeds a dashboard) or maintain a counter table.

## Other query-level choices
- Every statement is a **real prepared statement** (`ATTR_EMULATE_PREPARES=false`): no SQL injection, and plans are reusable.
- `SELECT` lists named columns, not `*`, and pagination is capped at 100 rows per page.
- Dynamic `UPDATE ... SET` column names come from a validator-controlled whitelist, never from request keys.
- Housekeeping (not scheduled by the app): `DELETE FROM refresh_tokens WHERE expires_at < NOW() - INTERVAL 30 DAY;` using `idx_refresh_expires`.
