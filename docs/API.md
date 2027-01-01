# EMS Backend API v1 Documentation

Base URL: `/api/v1`

Postman / Insomnia export: [EMS_API_Collection.json](postman/EMS_API_Collection.json)

## Middleware Pipeline

All `/api/v1/*` routes pass through:
1. `global.error` (`App\Http\Middleware\GlobalErrorHandlingMiddleware`): Catches unhandled exceptions and returns consistent JSON error payloads (`400`, `401`, `403`, `404`, `405`, `422`, `500`).
2. `validate.input` (`App\Http\Middleware\ValidateInputMiddleware`): Validates JSON syntax (`400` on malformed JSON), rejects null-byte payloads (`422`), validates `page`/`per_page` query bounds (`422`), and trims non-password strings.

Protected routes additionally pass through:
3. `authenticate.token` (`App\Http\Middleware\AuthenticateToken`): Verifies JWT Bearer tokens and attaches the `User` to `$request->user()` (`401` on missing/invalid/expired/blacklisted tokens).
4. `authorize.roles:<ROLES>` (`App\Http\Middleware\AuthorizeRoles`): Enforces RBAC using `App\Enums\UserRole` (`ADMIN`, `HR`, `EMPLOYEE`), returning `403` on insufficient permissions.

---

## Authentication Endpoints

| Method | Endpoint | Auth | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Public | API health check (`{"status": "ok"}`) |
| `POST` | `/api/v1/register` | Public | Register user (`EMPLOYEE` role), bcrypt (12 rounds), returns `201` with `user` + `token` |
| `POST` | `/api/v1/login` | Public | Validate credentials, return `user`, 15m `access_token`, 7d `refresh_token` |
| `POST` | `/api/v1/refresh` | Public | Refresh token via `refresh_token` body field or Bearer token (`200` with `access_token`) |
| `POST` | `/api/v1/logout` | `ADMIN,HR,EMPLOYEE` | Invalidate current JWT (`200`) |
| `GET` | `/api/v1/me` | `ADMIN,HR,EMPLOYEE` | Return current authenticated user profile without password (`200`) |

---

## Employee Endpoints

| Method | Endpoint | Roles | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/employees` | `ADMIN,HR,EMPLOYEE` | Paginated list (`page`, `per_page`, `search`, `department`, `designation`, `status`, `include_inactive`) |
| `POST` | `/api/v1/employees` | `ADMIN,HR` | Create employee (`201`) |
| `GET` | `/api/v1/employees/{employee}` | `ADMIN,HR,EMPLOYEE` | Get single employee (`200` or `404`) |
| `PUT/PATCH` | `/api/v1/employees/{employee}` | `ADMIN,HR` | Update employee fields (`200`) |
| `PATCH` | `/api/v1/employees/{employee}/deactivate` | `ADMIN,HR` | Set status `inactive` & soft-delete (`200`) |
| `PATCH` | `/api/v1/employees/{employee}/reactivate` | `ADMIN,HR` | Restore soft-deleted record & set status `active` (`200`) |
| `DELETE` | `/api/v1/employees/{employee}` | `ADMIN` | Permanently delete employee (`200`) |

---

## Attendance Endpoints

| Method | Endpoint | Roles | Description |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/attendances/clock-in` | `ADMIN,HR,EMPLOYEE` | Clock in for today (records timestamp, IP, device info; prevents duplicate same-day clock-in) |
| `POST` | `/api/v1/attendances/clock-out` | `ADMIN,HR,EMPLOYEE` | Clock out for today and compute `total_hours` |
| `GET` | `/api/v1/attendances` | `ADMIN,HR,EMPLOYEE` | Paginated list with `employee_id`, `date`, `from_date`, `to_date`, `status` filters |
| `GET` | `/api/v1/attendances/summary/daily` | `ADMIN,HR,EMPLOYEE` | Daily attendance counts (`date` optional, defaults to today) |
| `GET` | `/api/v1/attendances/summary/monthly` | `ADMIN,HR,EMPLOYEE` | Monthly per-employee `present_count`, `late_count`, `absent_count`, `half_day_count`, `total_hours` (`month=YYYY-MM`, `employee_id` optional) |
| `GET` | `/api/v1/attendances/{attendance}` | `ADMIN,HR,EMPLOYEE` | Get single attendance record |
| `POST` | `/api/v1/attendances/manual` | `ADMIN,HR` | Manual attendance entry / correction (`201` created or `200` updated) |

---

## Preparation for Leave APIs

Upcoming Attendance and Leave modules can plug directly into the existing middleware and route structure:
- Wrap endpoints in `Route::middleware('authenticate.token')` inside the `/api/v1` group (`global.error` + `validate.input` already applied).
- Use `authorize.roles:ADMIN,HR,EMPLOYEE` for self-service endpoints (check-in/out, submit leave request, view own records) and `authorize.roles:ADMIN,HR` for approval/management endpoints (approve/reject leave, team attendance reports).
- Reference `employees.id` via `foreignId('employee_id')->constrained('employees')->cascadeOnDelete()` in upcoming migrations.
