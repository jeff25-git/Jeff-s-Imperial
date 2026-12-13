<?php
declare(strict_types=1);

/** Database triggers keep business changes and their history in the same transaction. */
function register_activity_actor(PDO $pdo): void
{
    $pdo->sqliteCreateFunction('activity_actor', static function (): ?string {
        if (isset($GLOBALS['activity_actor_override'])) return $GLOBALS['activity_actor_override'];
        $user = $_SESSION['user'] ?? null;
        return $user ? $user['display_name'] . ' (@' . $user['username'] . ', ' . $user['role'] . ')' : null;
    }, 0);
}

function init_activity_log(PDO $pdo): void
{
    register_activity_actor($pdo);
    $exists = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='activity_log'")->fetchColumn();
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        actor TEXT NOT NULL,
        category TEXT NOT NULL,
        action TEXT NOT NULL,
        entity_id INTEGER,
        details TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
    CREATE INDEX IF NOT EXISTS activity_log_category_id ON activity_log(category, id)");

    // Old records describe known state, rather than inventing past status changes.
    if (!$exists) {
        $pdo->exec("INSERT INTO activity_log (actor, category, action, entity_id, details, created_at)
            SELECT username, 'Access', 'Login ' || status, id, 'Previously recorded login ' || status || ' (' || mode || ')', created_at
            FROM login_audit WHERE status IN ('success','failed') ORDER BY id");
        $pdo->exec("INSERT INTO activity_log (actor, category, action, entity_id, details, created_at)
            SELECT 'Historical record', 'Bookings', 'Existing booking', a.id,
            'Booking #' || a.id || ': ' || u.display_name || ' (@' || u.username || ') / ' || s.name || ' / PHP ' || s.price || ' / barber: ' || b.name || ' / ' || a.appointment_date || ' ' || a.appointment_time || ' / recorded status: ' || a.status || CASE WHEN a.notes != '' THEN ' / notes: ' || a.notes ELSE '' END,
            a.created_at FROM appointments a JOIN users u ON u.id=a.client_user_id JOIN services s ON s.id=a.service_id JOIN barbers b ON b.id=a.barber_id ORDER BY a.id");
    }

    $bookingDetails = "'Booking #' || NEW.id || ': ' || (SELECT display_name || ' (@' || username || ')' FROM users WHERE id=NEW.client_user_id) || ' / ' || (SELECT name || ' / PHP ' || price FROM services WHERE id=NEW.service_id) || ' / barber: ' || (SELECT name FROM barbers WHERE id=NEW.barber_id) || ' / ' || NEW.appointment_date || ' ' || NEW.appointment_time || ' / status: ' || NEW.status || CASE WHEN NEW.notes != '' THEN ' / notes: ' || NEW.notes ELSE '' END";
    $triggers = [
        'booking_created' => "AFTER INSERT ON appointments BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),'System'),'Bookings','Booking created',NEW.id,$bookingDetails); END",
        'booking_updated' => "AFTER UPDATE ON appointments WHEN OLD.status IS NOT NEW.status OR OLD.barber_id IS NOT NEW.barber_id OR OLD.service_id IS NOT NEW.service_id OR OLD.appointment_date IS NOT NEW.appointment_date OR OLD.appointment_time IS NOT NEW.appointment_time OR OLD.notes IS NOT NEW.notes BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),'System'),'Bookings','Booking updated',NEW.id,$bookingDetails || ' / previous status: ' || OLD.status || ' / previous schedule: ' || OLD.appointment_date || ' ' || OLD.appointment_time); END",
        'account_created' => "AFTER INSERT ON users BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),NEW.display_name || ' (@' || NEW.username || ')'),'Accounts','Account created',NEW.id,NEW.display_name || ' / @' || NEW.username || ' / role: ' || NEW.role); END",
        'account_updated' => "AFTER UPDATE ON users WHEN OLD.display_name IS NOT NEW.display_name OR OLD.image_path IS NOT NEW.image_path OR OLD.password_hash IS NOT NEW.password_hash OR OLD.role IS NOT NEW.role BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),NEW.display_name || ' (@' || NEW.username || ')'),'Accounts','Account updated',NEW.id,'@' || NEW.username || CASE WHEN OLD.display_name IS NOT NEW.display_name THEN ' / name: ' || OLD.display_name || ' to ' || NEW.display_name ELSE '' END || CASE WHEN OLD.image_path IS NOT NEW.image_path THEN ' / profile photo changed' ELSE '' END || CASE WHEN OLD.password_hash IS NOT NEW.password_hash THEN ' / password changed' ELSE '' END || CASE WHEN OLD.role IS NOT NEW.role THEN ' / role: ' || OLD.role || ' to ' || NEW.role ELSE '' END); END",
        'access_recorded' => "AFTER INSERT ON login_audit WHEN NEW.status IN ('success','failed') BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(NEW.username,'Access','Login ' || NEW.status,NEW.id,'Sign-in ' || NEW.status || ' for @' || NEW.username); END",
    ];
    foreach (['barbers' => 'Barbers', 'services' => 'Services'] as $table => $category) {
        $extra = $table === 'services' ? " || ' / PHP ' || NEW.price || ' / ' || NEW.duration_minutes || ' minutes'" : " || ' / specialty: ' || NEW.specialty";
        $triggers[$table . '_created'] = "AFTER INSERT ON $table BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),'System'),'$category','Created',NEW.id,NEW.name $extra); END";
        $triggers[$table . '_updated'] = "AFTER UPDATE ON $table BEGIN INSERT INTO activity_log(actor,category,action,entity_id,details) VALUES(COALESCE(activity_actor(),'System'),'$category','Updated',NEW.id,NEW.name $extra || ' / availability: ' || CASE WHEN OLD.active=1 THEN 'active' ELSE 'inactive' END || ' to ' || CASE WHEN NEW.active=1 THEN 'active' ELSE 'inactive' END); END";
    }
    foreach ($triggers as $name => $sql) $pdo->exec("CREATE TRIGGER IF NOT EXISTS activity_$name $sql");
}

function get_activity_log(PDO $pdo, int $page = 1, string $category = '', string $search = '', string $barberName = ''): array
{
    $where = ' WHERE 1=1';
    $params = [];
    if ($category !== '') { $where .= ' AND category = ?'; $params[] = $category; }
    if ($barberName !== '') {
        $where .= " AND instr(lower(details), lower(' / barber: ' || ? || ' / ')) > 0";
        $params[] = $barberName;
    }
    if ($search !== '') {
        $where .= ' AND (instr(lower(actor), lower(?)) > 0 OR instr(lower(details), lower(?)) > 0 OR instr(lower(action), lower(?)) > 0)';
        array_push($params, $search, $search, $search);
    }
    $count = $pdo->prepare('SELECT COUNT(*) FROM activity_log' . $where);
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / 25));
    $page = max(1, min($page, $pages));
    $stmt = $pdo->prepare('SELECT * FROM activity_log' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 25 OFFSET ' . (($page - 1) * 25));
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'pages' => $pages];
}
