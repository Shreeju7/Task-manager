# Task Manager — PHP REST API + MySQL + React

**Scope:** Tasks 1–3 (CRUD, authentication/authorization, database design), plus two of the Task 2 bonus items:
**refresh tokens** (rotating, with reuse detection) and **audit logging of admin actions**.
Optional Tasks 4–7 are not implemented.

## Layout
```
backend/   PHP 8.1+ API (no framework, no Composer dependencies)
  public/index.php        front controller + router + error handling
  src/Controllers/        AuthController, TaskController, AdminController
  src/                    Jwt, Auth (guards), Db, Audit, Http, Env
  bin/create_admin.php    CLI to create the first admin
database/  schema.sql, queries.sql, seed_bulk.sql
docs/DATABASE.md          schema rationale, index choices, EXPLAIN notes (Task 3)
frontend/  React 18 + Vite + react-router
```

## Run it
Requirements: PHP 8.1+ (pdo_mysql), MySQL 8.0.16+, Node 18+.

```bash
# 1. database
mysql -u root -p < database/schema.sql

# 2. backend
cd backend
cp .env.example .env            # set DB_* and JWT_SECRET (php -r "echo bin2hex(random_bytes(32));")
php bin/create_admin.php "Admin" admin@example.com 'ChangeMe123'
php -S localhost:8000 -t public public/index.php

# 3. frontend (new terminal) — Vite proxies /api to :8000
cd frontend
npm install && npm run dev      # http://localhost:5173
```
**Windows / XAMPP:** use `C:\xampp\php\php.exe` in place of `php`, run the backend commands from the `backend` folder, and
create the schema by importing `database/schema.sql` in phpMyAdmin. `.env` must be named exactly `.env` (copy of `.env.example`).
If the Vite proxy cannot reach the API on Windows, start PHP on `127.0.0.1:8000` and set the proxy target in `frontend/vite.config.js` to `http://127.0.0.1:8000`.
`schema.sql` also works on MariaDB 10.2+; `seed_bulk.sql` needs MySQL 8.

Register normal users in the UI; log in as the admin to see all tasks, the owner filter/picker and the Team overview page.
On Apache, point the vhost at `backend/public` (the included `.htaccess` forwards the Authorization header).

## API
All task/user/admin endpoints need `Authorization: Bearer <access token>`. Errors: `{"error":{"message":"…","details":{"field":"…"}}}`.

| Method & path | Notes | Success | Errors |
|---|---|---|---|
| `POST /api/auth/register` | name, email, password → creates a **user**-role account and signs in | 201 | 422, 409 duplicate email |
| `POST /api/auth/login` | email, password | 200 | 401, 422 |
| `POST /api/auth/refresh` | uses httpOnly cookie; rotates it | 200 | 401 |
| `POST /api/auth/logout` | revokes refresh token | 204 | |
| `GET /api/tasks?status=&page=&per_page=&owner_id=` | users: own tasks only; admins: all (`owner_id` filter); `per_page` ≤ 100 | 200 `{data, meta}` | 401, 422 |
| `POST /api/tasks` | title*, description, status, priority, due_date; admin may set `user_id` | 201 + Location | 401, 403, 422 |
| `GET /api/tasks/{id}` | | 200 | 401, 403, 404 |
| `PUT/PATCH /api/tasks/{id}` | only supplied fields change | 200 | 401, 403, 404, 422 |
| `DELETE /api/tasks/{id}` | | 204 | 401, 403, 404 |
| `GET /api/users`, `GET /api/admin/stats`, `GET /api/admin/audit-logs` | admin only | 200 | 401, 403 |

Validation (server and client): title required ≤150 chars; description ≤5000; status ∈ todo/in-progress/done;
priority ∈ low/medium/high; due_date a real `YYYY-MM-DD` date; password 8–72 chars with a letter and a digit; valid email.

## Security design (Task 2)
- **Passwords:** `password_hash` (bcrypt by default) / `password_verify`, rehash on login when the algorithm cost changes. Unknown-email logins do equal work, and the error is the same generic 401, so account existence isn't leaked.
- **Access token:** HS256 JWT, 15-minute lifetime, algorithm pinned, constant-time signature check. The user and role are re-read from the DB on each request, so deleting a user or changing a role takes effect immediately instead of at token expiry.
- **Refresh token:** random 256-bit value in an `HttpOnly; SameSite=Strict` cookie scoped to `/api/auth`; stored only as a SHA-256 hash; **rotated on every use**; replaying an already-rotated token revokes all of that user's sessions. 7-day expiry. Logout revokes it server-side.
- **Frontend:** the access token is kept in memory only (never localStorage). On load the app calls `/auth/refresh` to restore the session; a 401 triggers one silent refresh-and-retry, and if that fails the user is sent to login.
- **Authorization:** enforced in the API, not the UI. Ownership is checked in one place (`findAuthorized`); another user's task → **403**, nonexistent → 404; users can't set `user_id`, and registration can never create an admin. The React guards (`RequireAuth`, admin route, hidden owner column/filter/nav) are UX only.
- **Audit log:** every admin task create/update/delete records actor, action, task, owner, changes and IP (`audit_logs`, readable at `/api/admin/audit-logs`).

## Task 3 summary
See [docs/DATABASE.md](docs/DATABASE.md). Indexes: `tasks(user_id,status)` and `tasks(status)` (plus PK); ordering is `ORDER BY id DESC` so
InnoDB's implicit PK suffix yields sorted index reads with no filesort. The three app queries (user's tasks by status, admin view with owner join, per-user counts) are in `database/queries.sql`.

## Manual test checklist
1. Register a user → lands on "My tasks" (empty state shown).
2. Add, edit, change status inline, and delete a task; try an empty title and a bad date to see validation errors.
3. Filter by status and page through results (`per_page` is 10).
4. Log in as the admin: all tasks plus owner filter/picker and the Team overview page are visible; a regular user does not see them and `/admin` redirects to `/`.
5. As a regular user, `GET /api/tasks/{id}` for another user's task returns 403, and calling `/api/admin/stats` returns 403.
6. Call any task endpoint without a token → 401. Log out → refresh no longer restores the session.
7. Admin edits or deletes a task → a row appears in `GET /api/admin/audit-logs`.

## Known limitations / what I'd add next
- **EXPLAIN output:** the plans in `docs/DATABASE.md` are the expected plans for this schema, not captures from a live server. Reproduce them with `database/seed_bulk.sql` (MySQL 8) and the `EXPLAIN` statements in `database/queries.sql`.
- **No automated tests:** behaviour is covered by the manual checklist above rather than PHPUnit/Jest suites.
- **Password reset** (bonus) is not implemented. Design: `password_resets(user_id, token_hash, expires_at, used_at)`, a 30-minute single-use emailed token, and revoking all refresh tokens on reset.
- No login rate limiting or account lockout (add per-IP/per-email throttling, e.g. a `login_attempts` table or reverse-proxy limits).
- CSRF is mitigated by `SameSite=Strict` plus bearer-header auth (the cookie only works on `/api/auth`).
- Serve over HTTPS in production and set `COOKIE_SECURE=1`.