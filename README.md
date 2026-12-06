# Classroom Finder (v2: login + roles + calculated room status)

## Setup (XAMPP)
1. Copy this folder to `htdocs/classroom-finder`.
2. Start Apache and MySQL, then import `schema.sql` in phpMyAdmin.
   **This drops and recreates all tables, so it erases existing data.**
3. Open http://localhost/classroom-finder/

## Default admin
`admin@pup.edu.ph` / `Admin@12345`  — change this password right away.
To set a new one, run `php -r "echo password_hash('YourNewPassword', PASSWORD_DEFAULT);"`
and paste the result into `users.password_hash` for that row in phpMyAdmin.

## Roles
| Module                          | Student Leader | Class Officer | Faculty | Admin |
|---------------------------------|:-:|:-:|:-:|:-:|
| Room dashboard + check-in (own) | yes | yes | yes | yes |
| Reserve: org meeting (needs approval doc) | yes | | | yes (doc optional) |
| Reserve: class use (no doc)     | | yes | | yes |
| Equipment borrowing / return (own) | yes | yes | yes | yes |
| CSV schedule seeding            | | | yes | yes |
| User management, view IDs       | | | | yes |

Faculty accounts must be approved by the admin before they can log in.
Faculty/admin can also check in to CSV class schedules and return anyone's equipment.

## How room status works
Nothing is stored. On every dashboard load the server looks at today's schedules and the
current time (Asia/Manila):
Checked-In > Reserved > Scheduled > Vacant (the highest one covering "now" wins).
A reservation that is not checked in within 10 minutes of its start is released automatically.
Check-in opens 10 minutes before the start time. Settings: `config/room_logic.php`.
