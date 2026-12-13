Barber accounts
===============

Opening the application upgrades the existing database without resetting it.
Each active barber receives an account with role `barber`, linked by `users.barber_id`.

Username: `barber.<barber ID>` (for example, `barber.1`). If that username already
exists, a numeric suffix is added. Initial password: `Barber@123`.
Existing linked accounts and passwords are preserved on subsequent requests.

To list the exact usernames, run this SQL against db/barbershop.sqlite:

    SELECT b.name, u.username FROM barbers b
    JOIN users u ON u.barber_id = b.id WHERE b.active = 1;

Newly added or reactivated barbers receive accounts automatically if needed.
Deactivation blocks sign-in and existing sessions on protected requests.
Public signup still creates clients only. Admin controls remain admin-only.

The starter dashboard is public/barber-dashboard.php. Barbers can view their own
appointments; booking status changes remain with the administrator.
The initial password is for setup. An administrator can set a unique password for
each barber from Dashboard → Barbers → Set password. Passwords must be at least
8 characters and include uppercase, lowercase, and a number. The app stores only
password hashes.

