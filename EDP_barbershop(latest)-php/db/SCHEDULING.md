Automatic booking schedules
===========================

Clients submit a preferred date, barber and service. There is no manual time
selection; the server searches from 8 AM on that date and reserves the earliest
available opening. The shop is closed Sundays and recurring nationwide Philippine
holidays, including New Year's Day, Christmas, and Holy Week dates. Holiday names
appear on closed dates in the client calendar. The same closure check is enforced
when the server validates or assigns a booking. Eid, regional holidays, and extra
dates declared by yearly proclamation need to be added when officially announced.
A fully booked date moves to the next available date. The
scheduler considers the entire
service duration and conflicts for both the barber and client. Shop hours are
8 AM–6 PM Monday through Saturday. A service must finish by closing. If that day is full, the search
continues for up to 30 days. Reservations are serialized with a SQLite write lock.

The booking stays pending for 5 seconds, then becomes confirmed and creates a
persistent notification for that client. The dashboard checks every 2 seconds
and updates the appointment cards without interrupting a form being edited.
Admin approval and cancellation are removed from the booking API and controls;
admins still mark confirmed appointments completed.

Due bookings are processed on application database requests. An open client
dashboard makes those requests automatically. If nobody is visiting the website,
processing resumes on the next request; no email or SMS is sent.

For processing even while nobody has the website open, run this command every
minute using Windows Task Scheduler or your hosting scheduler:

    C:\xampp\php\php.exe "C:\xampp\htdocs\barbershop(latest)-php\db\run_scheduler.php"

This task is not installed automatically. The CLI entry point is web-inaccessible.

If the barber or service becomes unavailable before confirmation, the client
receives a notification to contact the shop. The booking remains pending with
the explanation shown to the admin. Existing pending bookings from today onward
join the queue on the initial upgrade; older pending bookings are preserved.
Automatic status changes are attributed to “Automatic scheduler” in Transactions.
