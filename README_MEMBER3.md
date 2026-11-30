# Member 3: Delivery Update and Admin Dashboard

## Files
| File | Purpose |
|---|---|
| `auth.php` | Shared: role check (verified in DB on every request), CSRF, logging, upload validation, layouts |
| `admin_dashboard.php`, `admin.css` | Admin: totals, status chart, recent activity (no recipient data) |
| `assign_parcel.php` | Admin: assign / reassign parcels to active riders |
| `rider_parcels.php` | Rider: assigned parcels only |
| `rider_update.php` | Rider: Out for Delivery / Delivered / Failed + one proof photo |
| `view_proof.php` | Admin or assigned rider: serves a photo through a permission check |
| `retention.php` | Admin: anonymise recipient data and delete photos after 12 months (P3) |
| `.htaccess`, `.user.ini` | Block `.env` / SQL files, hide errors, upload limits |
| `m3_schema.sql` | Optional database changes |
| `tests/security_test_plan.md` | Test cases to run and fill in |

## Database order
1. Member 1's `users` and `audit_logs` tables
2. `m2_schema.sql` (creates `parcels`, `status_history`, `m2_parcel_details`, `tracking_lookups`)
3. `m3_schema.sql` (optional)

## Tables used
- `parcels`: status and assigned rider
- `status_history`: who changed what, when, and the photo file name (public tracking reads it)
- `m2_parcel_details`: seller and weight (read only)

## Setup
- Needs PHP 8.0+ with `pdo_mysql`, `fileinfo`, `mbstring`; `gd` recommended (re-encodes photos).
- Photos are saved in `../private_uploads` (outside the web root). If the host does not allow that,
  they go to `uploads_protected/` with a deny-all `.htaccess`. To force a path, set
  `UPLOAD_DIR=/absolute/path` in `.env`. Check which one your host uses.
