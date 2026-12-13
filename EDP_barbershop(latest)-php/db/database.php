<?php
/**
 * db/database.php
 * JEFF'S IMPERIAL Barbershop — database layer (PHP / PDO / SQLite).
 *
 * Include this file from any script that needs the database:
 *   require_once __DIR__ . '/../db/database.php';
 * It exposes a ready-to-use $pdo connection plus a few helper functions.
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

const DB_PATH = __DIR__ . '/barbershop.sqlite';

function get_pdo(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        init_database($pdo);
        process_scheduled_appointments($pdo);
    }

    return $pdo;
}

function init_database(PDO $pdo): void
{
    require_once __DIR__ . '/activity.php';
    register_activity_actor($pdo);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL CHECK(role IN ('admin','client','barber')),
            display_name TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            status TEXT NOT NULL CHECK(status IN ('attempt','success','failed')),
            mode TEXT NOT NULL CHECK(mode IN ('synchronous','asynchronous')),
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
    ");

    $pdo->exec("CREATE TABLE IF NOT EXISTS app_meta (
        meta_key TEXT PRIMARY KEY,
        meta_value TEXT NOT NULL
    )");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS barbers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            specialty TEXT NOT NULL,
            bio TEXT NOT NULL DEFAULT '',
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS services (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            price INTEGER NOT NULL,
            duration_minutes INTEGER NOT NULL,
            active INTEGER NOT NULL DEFAULT 1,
            category TEXT NOT NULL DEFAULT 'Adult',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS appointments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            client_user_id INTEGER NOT NULL,
            barber_id INTEGER NOT NULL,
            service_id INTEGER NOT NULL,
            appointment_date TEXT NOT NULL,
            appointment_time TEXT NOT NULL,
            status TEXT NOT NULL CHECK(status IN ('pending','confirmed','completed','cancelled')) DEFAULT 'pending',
            notes TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            FOREIGN KEY(client_user_id) REFERENCES users(id),
            FOREIGN KEY(barber_id) REFERENCES barbers(id),
            FOREIGN KEY(service_id) REFERENCES services(id)
        );
    ");

    $userColumns = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('image_path', $userColumns, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN image_path TEXT NOT NULL DEFAULT ''");
    }
    $barberColumns = $pdo->query('PRAGMA table_info(barbers)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('image_path', $barberColumns, true)) {
        $pdo->exec("ALTER TABLE barbers ADD COLUMN image_path TEXT NOT NULL DEFAULT ''");
    }
    $serviceColumns = $pdo->query('PRAGMA table_info(services)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('image_path', $serviceColumns, true)) {
        $pdo->exec("ALTER TABLE services ADD COLUMN image_path TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('category', $serviceColumns, true)) {
        $pdo->exec("ALTER TABLE services ADD COLUMN category TEXT NOT NULL DEFAULT 'Adult'");
    }
    $pdo->exec("UPDATE services SET category = CASE
        WHEN lower(name) LIKE '%kid%' OR lower(name) LIKE '%child%' THEN 'Kids'
        WHEN lower(name) LIKE '%teen%' THEN 'Teenager'
        ELSE category END");
    $appointmentColumns = $pdo->query('PRAGMA table_info(appointments)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('completed_at', $appointmentColumns, true)) {
        $pdo->exec('ALTER TABLE appointments ADD COLUMN completed_at TEXT DEFAULT NULL');
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($count === 0) {
        $insert = $pdo->prepare('
            INSERT INTO users (username, password_hash, role, display_name)
            VALUES (:username, :password_hash, :role, :display_name)
        ');

        $seedUsers = [
            [
                'username' => 'admin',
                'password' => 'Barber@Admin1',
                'role' => 'admin',
                'display_name' => 'Master Barber Reyes',
            ],
            [
                'username' => 'client',
                'password' => 'Client@123',
                'role' => 'client',
                'display_name' => 'Alex Santos',
            ],
        ];

        foreach ($seedUsers as $u) {
            $insert->execute([
                ':username' => $u['username'],
                ':password_hash' => password_hash($u['password'], PASSWORD_BCRYPT),
                ':role' => $u['role'],
                ':display_name' => $u['display_name'],
            ]);
        }

        // A couple of extra client accounts so the admin side doesn't look empty.
        $extraClients = [
            ['username' => 'jomar', 'password' => 'Client@123', 'display_name' => 'Jomar Dizon'],
            ['username' => 'lianne', 'password' => 'Client@123', 'display_name' => 'Lianne Cruz'],
        ];
        foreach ($extraClients as $u) {
            $insert->execute([
                ':username' => $u['username'],
                ':password_hash' => password_hash($u['password'], PASSWORD_BCRYPT),
                ':role' => 'client',
                ':display_name' => $u['display_name'],
            ]);
        }
    }

    migrate_barber_users($pdo);
    seed_shop_data($pdo);
    provision_barber_accounts($pdo);
    require_once __DIR__ . '/activity.php';
    init_activity_log($pdo);
    require_once __DIR__ . '/scheduling.php';
    init_scheduling($pdo);
}

/** Preserve existing IDs, passwords, photos and appointment references. */
function migrate_barber_users(PDO $pdo): void
{
    $schema = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
    if (!str_contains($schema, "'barber'")) {
        $pdo->beginTransaction();
        try {
            $pdo->exec("CREATE TABLE users_barber_migration (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL CHECK(role IN ('admin','client','barber')),
                display_name TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                image_path TEXT NOT NULL DEFAULT ''
            )");
            $pdo->exec('INSERT INTO users_barber_migration SELECT id, username, password_hash, role, display_name, created_at, image_path FROM users');
            $pdo->exec('DROP TABLE users');
            $pdo->exec('ALTER TABLE users_barber_migration RENAME TO users');
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
    $columns = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('barber_id', $columns, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN barber_id INTEGER REFERENCES barbers(id)');
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS users_barber_id ON users(barber_id)');
}

/** Accounts are created once; reactivation never resets a password. */
function provision_barber_accounts(PDO $pdo): void
{
    $rows = $pdo->query("SELECT b.* FROM barbers b LEFT JOIN users u ON u.barber_id = b.id WHERE b.active = 1 AND u.id IS NULL")->fetchAll(PDO::FETCH_ASSOC);
    $insert = $pdo->prepare("INSERT OR IGNORE INTO users (username, password_hash, role, display_name, barber_id, image_path) VALUES (?, ?, 'barber', ?, ?, ?)");
    foreach ($rows as $barber) {
        $base = 'barber.' . $barber['id'];
        $username = $base;
        $suffix = 1;
        while (find_user_by_username($pdo, $username) !== false) $username = $base . '.' . $suffix++;
        $insert->execute([$username, password_hash('Barber@123', PASSWORD_BCRYPT), $barber['name'], $barber['id'], $barber['image_path']]);
    }
}

function active_barber_for_user(PDO $pdo, int $userId): array|false
{
    $stmt = $pdo->prepare("SELECT b.* FROM barbers b JOIN users u ON u.barber_id = b.id WHERE u.id = ? AND u.role = 'barber' AND b.active = 1");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function get_barber_appointments(PDO $pdo, int $barberId): array
{
    $stmt = $pdo->prepare('SELECT a.*, u.display_name AS client_name, s.name AS service_name FROM appointments a JOIN users u ON u.id = a.client_user_id JOIN services s ON s.id = a.service_id WHERE a.barber_id = ? ORDER BY a.appointment_date, a.appointment_time, a.id');
    $stmt->execute([$barberId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function seed_shop_data(PDO $pdo): void
{
    $barberCount = (int) $pdo->query('SELECT COUNT(*) FROM barbers')->fetchColumn();
    if ($barberCount === 0) {
        $insert = $pdo->prepare('INSERT INTO barbers (name, specialty, bio, active) VALUES (:name, :specialty, :bio, :active)');
        $barbers = [
            ['name' => 'Master Reyes', 'specialty' => 'Classic cuts & straight razor', 'bio' => '20 years behind the chair. If it involves a hot towel, he is your man.', 'active' => 1],
            ['name' => 'Dominic Cruz', 'specialty' => 'Beard sculpting', 'bio' => 'Turns patchy beards into full ones. Mostly through witchcraft.', 'active' => 1],
            ['name' => 'Ken Villanueva', 'specialty' => 'Skin fades & modern styles', 'bio' => 'TikTok famous for a two-minute fade. Books up fast.', 'active' => 1],
            ['name' => 'Paolo Santos', 'specialty' => 'Kids cuts & first haircuts', 'bio' => 'Patient with squirmy toddlers and picky teenagers alike.', 'active' => 1],
            ['name' => 'Ramil Torres', 'specialty' => 'Hot towel shaves', 'bio' => 'The reason regulars fall asleep in the chair.', 'active' => 1],
        ];
        foreach ($barbers as $b) {
            $insert->execute([':name' => $b['name'], ':specialty' => $b['specialty'], ':bio' => $b['bio'], ':active' => $b['active']]);
        }
    }

    $serviceCount = (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn();
    $servicesSeeded = (string) ($pdo->query("SELECT meta_value FROM app_meta WHERE meta_key = 'default_services_seeded'")->fetchColumn() ?: '');
    if ($serviceCount === 0 && $servicesSeeded !== '1') {
        $insert = $pdo->prepare('INSERT INTO services (name, description, price, duration_minutes, active) VALUES (:name, :description, :price, :duration, :active)');
        $services = [
            ['name' => 'Classic Haircut', 'description' => 'Scissor-over-comb, tapered, finished with a clean line.', 'price' => 250, 'duration' => 30, 'active' => 1],
            ['name' => 'Skin Fade', 'description' => 'Bald-to-blend fade, any length on top.', 'price' => 350, 'duration' => 45, 'active' => 1],
            ['name' => 'Beard Trim & Line-up', 'description' => 'Shape, trim, and razor-sharp edges.', 'price' => 150, 'duration' => 20, 'active' => 1],
            ['name' => 'Hot Towel Shave', 'description' => 'Old-school straight razor shave with hot towel prep.', 'price' => 300, 'duration' => 30, 'active' => 1],
            ['name' => 'Hair & Beard Combo', 'description' => 'Full haircut plus beard sculpt, our most-booked service.', 'price' => 450, 'duration' => 60, 'active' => 1],
            ['name' => "Kid's Cut (12 & under)", 'description' => 'Gentle, quick, and comes with a lollipop.', 'price' => 200, 'duration' => 25, 'active' => 1],
        ];
        foreach ($services as $s) {
            $insert->execute([':name' => $s['name'], ':description' => $s['description'], ':price' => $s['price'], ':duration' => $s['duration'], ':active' => $s['active']]);
        }
    }

    // Seed default menu options once so deleted services stay deleted.
    if ($servicesSeeded !== '1') {
    $additionalServices = [
        ['name' => 'Buzz Cut', 'description' => 'A neat, even clipper cut with a clean neckline.', 'price' => 180, 'duration' => 20],
        ['name' => 'Scissor Cut', 'description' => 'A tailored cut shaped with scissors and finished to suit your style.', 'price' => 300, 'duration' => 40],
        ['name' => 'Crew Cut', 'description' => 'A timeless short style with a tidy taper and clean finish.', 'price' => 250, 'duration' => 30],
        ['name' => 'Mustache Trim', 'description' => 'A careful mustache shape and tidy-up with clean edges.', 'price' => 100, 'duration' => 15],
        ['name' => 'Head Shave', 'description' => 'A smooth head shave with a clean, comfortable finish.', 'price' => 250, 'duration' => 30],
        ['name' => 'Hair Wash & Style', 'description' => 'A refreshing wash followed by a simple styled finish.', 'price' => 150, 'duration' => 20],
        ['name' => 'Kids Gentle Cut', 'description' => 'A patient, comfortable haircut with a neat finish for younger clients.', 'price' => 180, 'duration' => 25, 'category' => 'Kids'],
        ['name' => 'Kids Style Cut', 'description' => 'A fun, easy-to-maintain style with a tidy neckline.', 'price' => 220, 'duration' => 30, 'category' => 'Kids'],
        ['name' => 'Teen Style Cut', 'description' => 'A current, personalized haircut shaped around your preferred look.', 'price' => 250, 'duration' => 35, 'category' => 'Teenager'],
        ['name' => 'Teen Fade', 'description' => 'A clean fade with a styled top, tailored to your look.', 'price' => 300, 'duration' => 40, 'category' => 'Teenager'],
        ['name' => 'Teen School-Ready Cut', 'description' => 'A fresh, tidy cut that is easy to maintain for school days.', 'price' => 220, 'duration' => 30, 'category' => 'Teenager'],
    ];
    $findService = $pdo->prepare('SELECT id FROM services WHERE name = :name LIMIT 1');
    $addService = $pdo->prepare('INSERT INTO services (name, description, price, duration_minutes, active) VALUES (:name, :description, :price, :duration, 1)');
    foreach ($additionalServices as $service) {
        $findService->execute([':name' => $service['name']]);
        if (!$findService->fetchColumn()) {
            $addService->execute([
                ':name' => $service['name'], ':description' => $service['description'],
                ':price' => $service['price'], ':duration' => $service['duration'],
            ]);
            if (isset($service['category']) && $service['category'] !== 'Adult') {
                $categoryUpdate = $pdo->prepare('UPDATE services SET category = :category WHERE name = :name');
                $categoryUpdate->execute([':category' => $service['category'], ':name' => $service['name']]);
            }
        }
    }
    $markServicesSeeded = $pdo->prepare("INSERT OR REPLACE INTO app_meta (meta_key, meta_value) VALUES ('default_services_seeded', '1')");
    $markServicesSeeded->execute();
    }

    $apptCount = (int) $pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn();
    if ($apptCount === 0) {
        $insert = $pdo->prepare('
            INSERT INTO appointments (client_user_id, barber_id, service_id, appointment_date, appointment_time, status, notes)
            VALUES (:client, :barber, :service, :date, :time, :status, :notes)
        ');
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $saturday = date('Y-m-d', strtotime('next saturday'));

        $seedAppointments = [
            ['client' => 2, 'barber' => 1, 'service' => 5, 'date' => $today, 'time' => '10:00', 'status' => 'completed', 'notes' => ''],
            ['client' => 3, 'barber' => 3, 'service' => 2, 'date' => $today, 'time' => '11:30', 'status' => 'completed', 'notes' => ''],
            ['client' => 4, 'barber' => 2, 'service' => 3, 'date' => $today, 'time' => '13:00', 'status' => 'confirmed', 'notes' => ''],
            ['client' => 2, 'barber' => 1, 'service' => 4, 'date' => $today, 'time' => '15:30', 'status' => 'pending', 'notes' => ''],
            ['client' => 3, 'barber' => 5, 'service' => 1, 'date' => $tomorrow, 'time' => '09:30', 'status' => 'confirmed', 'notes' => ''],
            ['client' => 2, 'barber' => 1, 'service' => 2, 'date' => $saturday, 'time' => '14:30', 'status' => 'confirmed', 'notes' => 'Skin fade + beard line, regular Saturday slot.'],
            ['client' => 4, 'barber' => 4, 'service' => 6, 'date' => $tomorrow, 'time' => '16:00', 'status' => 'pending', 'notes' => ''],
        ];
        foreach ($seedAppointments as $a) {
            $insert->execute([
                ':client' => $a['client'], ':barber' => $a['barber'], ':service' => $a['service'],
                ':date' => $a['date'], ':time' => $a['time'], ':status' => $a['status'], ':notes' => $a['notes'],
            ]);
        }
    }
}

function find_user_by_username(PDO $pdo, string $username): array|false
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username');
    $stmt->execute([':username' => $username]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? false : $row;
}

/** Create a self-registered client. Admin accounts are intentionally seed-only. */
function create_client_user(PDO $pdo, string $displayName, string $username, string $password): array
{
    $stmt = $pdo->prepare('
        INSERT INTO users (username, password_hash, role, display_name)
        VALUES (:username, :password_hash, \'client\', :display_name)
    ');
    $stmt->execute([
        ':username' => $username,
        ':password_hash' => password_hash($password, PASSWORD_BCRYPT),
        ':display_name' => $displayName,
    ]);

    return [
        'id' => (int) $pdo->lastInsertId(),
        'username' => $username,
        'role' => 'client',
        'display_name' => $displayName,
    ];
}

function update_client_password(PDO $pdo, int $userId, string $password): void
{
    $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = \'client\'');
    $stmt->execute([
        ':password_hash' => password_hash($password, PASSWORD_BCRYPT),
        ':id' => $userId,
    ]);
}

function log_audit(PDO $pdo, string $username, string $status, string $mode): void
{
    $stmt = $pdo->prepare('
        INSERT INTO login_audit (username, status, mode) VALUES (:u, :s, :m)
    ');
    $stmt->execute([':u' => $username, ':s' => $status, ':m' => $mode]);
}

function get_recent_audit(PDO $pdo, int $limit = 10): array
{
    $stmt = $pdo->prepare('SELECT * FROM login_audit ORDER BY id DESC LIMIT :lim');
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ---------------------------------------------------------------------
 * Barbers
 * ------------------------------------------------------------------- */

function get_barbers(PDO $pdo, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM barbers' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name ASC';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function create_barber(PDO $pdo, string $name, string $specialty, string $bio, string $imagePath = ''): int
{
    $stmt = $pdo->prepare('INSERT INTO barbers (name, specialty, bio, active, image_path) VALUES (:n, :s, :b, 1, :image)');
    $stmt->execute([':n' => $name, ':s' => $specialty, ':b' => $bio, ':image' => $imagePath]);
    $id = (int) $pdo->lastInsertId();
    provision_barber_accounts($pdo);
    return $id;
}

function update_barber(PDO $pdo, int $id, string $name, string $specialty, string $bio, ?string $imagePath = null): void
{
    if ($imagePath === null) {
        $stmt = $pdo->prepare('UPDATE barbers SET name = :n, specialty = :s, bio = :b WHERE id = :id');
        $stmt->execute([':n' => $name, ':s' => $specialty, ':b' => $bio, ':id' => $id]);
        $account = $pdo->prepare("UPDATE users SET display_name = :name WHERE barber_id = :id AND role = 'barber'");
        $account->execute([':name' => $name, ':id' => $id]);
        return;
    }

    $stmt = $pdo->prepare('UPDATE barbers SET name = :n, specialty = :s, bio = :b, image_path = :image WHERE id = :id');
    $stmt->execute([':n' => $name, ':s' => $specialty, ':b' => $bio, ':image' => $imagePath, ':id' => $id]);
    $account = $pdo->prepare("UPDATE users SET display_name = :name, image_path = :image WHERE barber_id = :id AND role = 'barber'");
    $account->execute([':name' => $name, ':image' => $imagePath, ':id' => $id]);
}

function set_barber_active(PDO $pdo, int $id, bool $active): void
{
    $stmt = $pdo->prepare('UPDATE barbers SET active = :a WHERE id = :id');
    $stmt->execute([':a' => $active ? 1 : 0, ':id' => $id]);
    if ($active) provision_barber_accounts($pdo);
}

/* ---------------------------------------------------------------------
 * Services
 * ------------------------------------------------------------------- */

function get_services(PDO $pdo, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM services' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY price ASC';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function create_service(PDO $pdo, string $name, string $description, int $price, int $duration, string $imagePath = '', string $category = 'Adult'): int
{
    $stmt = $pdo->prepare('INSERT INTO services (name, description, price, duration_minutes, active, image_path, category) VALUES (:n, :d, :p, :dur, 1, :image, :category)');
    $stmt->execute([':n' => $name, ':d' => $description, ':p' => $price, ':dur' => $duration, ':image' => $imagePath, ':category' => $category]);
    return (int) $pdo->lastInsertId();
}

function update_service(PDO $pdo, int $id, string $name, string $description, int $price, int $duration, string $imagePath, string $category): void
{
    $stmt = $pdo->prepare('UPDATE services SET name = :name, description = :description, price = :price, duration_minutes = :duration, image_path = :image, category = :category WHERE id = :id');
    $stmt->execute([':name' => $name, ':description' => $description, ':price' => $price, ':duration' => $duration, ':image' => $imagePath, ':category' => $category, ':id' => $id]);
}

function delete_service(PDO $pdo, int $id): void
{
    $stmt = $pdo->prepare('DELETE FROM services WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

function set_service_active(PDO $pdo, int $id, bool $active): void
{
    $stmt = $pdo->prepare('UPDATE services SET active = :a WHERE id = :id');
    $stmt->execute([':a' => $active ? 1 : 0, ':id' => $id]);
}

/* ---------------------------------------------------------------------
 * Appointments
 * ------------------------------------------------------------------- */

function get_appointments(PDO $pdo, ?int $clientUserId = null): array
{
    $sql = "
        SELECT a.*, u.display_name AS client_name, b.name AS barber_name,
               s.name AS service_name, s.price AS service_price, s.duration_minutes
        FROM appointments a
        JOIN users u ON u.id = a.client_user_id
        JOIN barbers b ON b.id = a.barber_id
        JOIN services s ON s.id = a.service_id
    ";
    if ($clientUserId !== null) {
        $sql .= ' WHERE a.client_user_id = :cid';
    }
    $sql .= $clientUserId === null
        ? ' ORDER BY a.created_at DESC, a.id DESC'
        : ' ORDER BY a.appointment_date ASC, a.appointment_time ASC, a.id ASC';

    $stmt = $pdo->prepare($sql);
    if ($clientUserId !== null) {
        $stmt->execute([':cid' => $clientUserId]);
    } else {
        $stmt->execute();
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_client_visit_history(PDO $pdo, int $clientUserId): array
{
    $stmt = $pdo->prepare("SELECT a.*, b.name AS barber_name, s.name AS service_name,
        s.price AS service_price,
        COALESCE(a.completed_at, a.appointment_date || ' ' || a.appointment_time) AS visit_at
        FROM appointments a
        JOIN barbers b ON b.id = a.barber_id
        JOIN services s ON s.id = a.service_id
        WHERE a.client_user_id = :client AND a.status = 'completed'
        ORDER BY visit_at DESC, a.id DESC");
    $stmt->execute([':client' => $clientUserId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function create_appointment(PDO $pdo, int $clientUserId, int $barberId, int $serviceId, string $date, string $time, string $notes = ''): int
{
    $stmt = $pdo->prepare('
        INSERT INTO appointments (client_user_id, barber_id, service_id, appointment_date, appointment_time, status, notes)
        VALUES (:c, :b, :s, :d, :t, \'pending\', :n)
    ');
    $stmt->execute([':c' => $clientUserId, ':b' => $barberId, ':s' => $serviceId, ':d' => $date, ':t' => $time, ':n' => $notes]);
    return (int) $pdo->lastInsertId();
}

/** Ownership, active-account, and scheduled-start checks are part of the update itself. */
function complete_barber_appointment(PDO $pdo, int $userId, int $appointmentId): bool
{
    $stmt = $pdo->prepare("UPDATE appointments SET status = 'completed', completed_at = :completed_at
        WHERE id = :id AND status = 'confirmed' AND barber_id = (
            SELECT b.id FROM barbers b JOIN users u ON u.barber_id = b.id
            WHERE u.id = :user_id AND u.role = 'barber' AND b.active = 1
        ) AND appointment_date || ' ' || appointment_time <= :scheduled_now");
    $stmt->execute([
        ':completed_at' => date('Y-m-d H:i:s'),
        ':scheduled_now' => date('Y-m-d H:i'),
        ':id' => $appointmentId,
        ':user_id' => $userId,
    ]);
    return $stmt->rowCount() === 1;
}

function update_appointment_status(PDO $pdo, int $id, string $status): bool
{
    if (!in_array($status, ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
        return false;
    }
    // Check the current state in the UPDATE so concurrent requests cannot skip steps.
    $stmt = $pdo->prepare("UPDATE appointments SET
        completed_at = CASE WHEN :s = 'completed' THEN :completed_at ELSE NULL END,
        status = :s WHERE id = :id AND (
            (status = 'pending' AND :s IN ('confirmed', 'cancelled'))
            OR (status = 'confirmed' AND :s IN ('completed', 'cancelled'))
        )");
    $stmt->execute([':s' => $status, ':id' => $id, ':completed_at' => date('Y-m-d H:i:s')]);
    return $stmt->rowCount() > 0;
}

/* ---------------------------------------------------------------------
 * Dashboard stats
 * ------------------------------------------------------------------- */

function get_admin_stats(PDO $pdo): array
{
    $today = date('Y-m-d');

    // A seven-day snapshot for the admin overview chart (including quiet days).
    $trendStart = date('Y-m-d', strtotime('-6 days'));
    $trendStmt = $pdo->prepare("SELECT a.appointment_date AS day,
        SUM(CASE WHEN a.status != 'cancelled' THEN 1 ELSE 0 END) AS bookings,
        SUM(CASE WHEN a.status = 'completed' THEN s.price ELSE 0 END) AS revenue
        FROM appointments a JOIN services s ON s.id = a.service_id
        WHERE a.appointment_date BETWEEN :start AND :end GROUP BY a.appointment_date");
    $trendStmt->execute([':start' => $trendStart, ':end' => $today]);
    $trendRows = [];
    foreach ($trendStmt->fetchAll(PDO::FETCH_ASSOC) as $row) $trendRows[$row['day']] = $row;
    $weeklyTrend = [];
    for ($offset = 6; $offset >= 0; $offset--) {
        $day = date('Y-m-d', strtotime('-' . $offset . ' days'));
        $weeklyTrend[] = ['date' => $day, 'label' => date('D', strtotime($day)),
            'bookings' => (int)($trendRows[$day]['bookings'] ?? 0),
            'revenue' => (int)($trendRows[$day]['revenue'] ?? 0)];
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = :d AND status != 'cancelled'");
    $stmt->execute([':d' => $today]);
    $bookedToday = (int) $stmt->fetchColumn();

    $activeBarbers = (int) $pdo->query('SELECT COUNT(*) FROM barbers WHERE active = 1')->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(s.price), 0)
        FROM appointments a JOIN services s ON s.id = a.service_id
        WHERE COALESCE(substr(a.completed_at, 1, 10), a.appointment_date) = :d AND a.status = 'completed'
    ");
    $stmt->execute([':d' => $today]);
    $revenueToday = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = :d AND status = 'pending'");
    $stmt->execute([':d' => $today]);
    $pendingToday = (int) $stmt->fetchColumn();

    return [
        'booked_today' => $bookedToday,
        'booked_total' => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status != 'cancelled'")->fetchColumn(),
        'active_barbers' => $activeBarbers,
        'revenue_today' => $revenueToday,
        'pending_today' => $pendingToday,
        'upcoming_bookings' => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date > '" . $today . "' AND status IN ('pending','confirmed')")->fetchColumn(),
        'pending_total' => (int) $pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'pending'")->fetchColumn(),
        'revenue_total' => (int) $pdo->query("SELECT COALESCE(SUM(s.price), 0) FROM appointments a JOIN services s ON s.id = a.service_id WHERE a.status = 'completed'")->fetchColumn(),
        'weekly_trend' => $weeklyTrend,
    ];
}

function get_client_stats(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM appointments
        WHERE client_user_id = :u AND status = 'completed'
    ");
    $stmt->execute([':u' => $userId]);
    $completed = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT a.*, b.name AS barber_name, s.name AS service_name
        FROM appointments a JOIN barbers b ON b.id = a.barber_id JOIN services s ON s.id = a.service_id
        WHERE a.client_user_id = :u AND a.status IN ('pending','confirmed') AND a.appointment_date >= :today
        ORDER BY a.appointment_date ASC, a.appointment_time ASC
        LIMIT 1
    ");
    $stmt->execute([':u' => $userId, ':today' => date('Y-m-d')]);
    $next = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $stmt = $pdo->prepare("
        SELECT b.name, COUNT(*) as cnt FROM appointments a JOIN barbers b ON b.id = a.barber_id
        WHERE a.client_user_id = :u GROUP BY a.barber_id ORDER BY cnt DESC LIMIT 1
    ");
    $stmt->execute([':u' => $userId]);
    $favBarber = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    return [
        'loyalty_punches' => $completed % 10,
        'loyalty_total' => $completed,
        'next_appointment' => $next,
        'favorite_barber' => $favBarber,
    ];
}
