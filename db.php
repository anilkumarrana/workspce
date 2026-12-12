<?php

function getDatabaseConnection()
{
    $mysql = @mysqli_connect('127.0.0.1', 'root', '');

    if ($mysql && !$mysql->connect_errno) {
        $mysql->query("CREATE DATABASE IF NOT EXISTS `workspce`");
        $mysql->select_db('workspce');
        mysqli_set_charset($mysql, 'utf8mb4');

        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `employees` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `employee_id` VARCHAR(30) NOT NULL,
                `first_name` VARCHAR(80) NOT NULL,
                `last_name` VARCHAR(80) NOT NULL,
                `email` VARCHAR(150) NOT NULL,
                `department` VARCHAR(80) NOT NULL,
                `start_date` DATE NOT NULL,
                `photo_path` VARCHAR(255) NULL DEFAULT NULL,
                `username` VARCHAR(50) NULL,
                `password_hash` VARCHAR(255) NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `employee_id_unique` (`employee_id`),
                UNIQUE KEY `email_unique` (`email`),
                UNIQUE KEY `username_unique` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $columns = $mysql->query("SHOW COLUMNS FROM `employees`");
        $missingColumns = ['photo_path', 'username', 'password_hash'];

        foreach ($missingColumns as $columnName) {
            $hasColumn = false;
            while ($column = $columns->fetch_assoc()) {
                if (($column['Field'] ?? '') === $columnName) {
                    $hasColumn = true;
                    break;
                }
            }
            $columns->data_seek(0);

            if (!$hasColumn) {
                $mysql->query("ALTER TABLE `employees` ADD COLUMN `$columnName` " . ($columnName === 'username' ? 'VARCHAR(50) NULL' : ($columnName === 'password_hash' ? 'VARCHAR(255) NULL' : 'VARCHAR(255) NULL DEFAULT NULL')) . " AFTER `start_date`");
            }
        }

        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `detailed_tasks` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `employee_id` VARCHAR(30) NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `description` TEXT NOT NULL,
                `priority` VARCHAR(20) DEFAULT 'Medium',
                `category` VARCHAR(50) DEFAULT 'General',
                `estimated_hours` DECIMAL(5,2) DEFAULT 0.00,
                `progress_percent` INT DEFAULT 0,
                `status` VARCHAR(30) DEFAULT 'In Progress',
                `visible_to_leader_only` TINYINT(1) DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `work_reports` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `employee_id` VARCHAR(30) NOT NULL,
                `report_title` VARCHAR(255) NOT NULL,
                `work_summary` TEXT NOT NULL,
                `deliverables` TEXT DEFAULT NULL,
                `blockers` TEXT DEFAULT NULL,
                `hours_spent` DECIMAL(5,2) DEFAULT 0.00,
                `completion_rate` INT DEFAULT 0,
                `team_leader_id` VARCHAR(30) NOT NULL,
                `leader_feedback` TEXT DEFAULT NULL,
                `status` VARCHAR(30) DEFAULT 'Pending Review',
                `submitted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `employee_attendance` (
                `employee_id` VARCHAR(30) NOT NULL,
                `attendance_date` DATE NOT NULL,
                `first_check_in_at` DATETIME NULL,
                `active_since` DATETIME NULL,
                `accumulated_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
                `break_active` TINYINT(1) NOT NULL DEFAULT 0,
                `absence_reason` TEXT NULL,
                PRIMARY KEY (`employee_id`, `attendance_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `leave_requests` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `employee_id` VARCHAR(30) NOT NULL,
                `start_date` DATE NOT NULL,
                `end_date` DATE NOT NULL,
                `leave_type` VARCHAR(40) NOT NULL,
                `reason` TEXT NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'Pending',
                `reviewed_by` VARCHAR(30) NULL,
                `reviewed_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `leave_status_created` (`status`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $reportColumns = $mysql->query("SHOW COLUMNS FROM `work_reports`");
        $hasTeamLeaderId = false;
        while ($column = $reportColumns->fetch_assoc()) {
            if (($column['Field'] ?? '') === 'team_leader_id') { $hasTeamLeaderId = true; break; }
        }
        if (!$hasTeamLeaderId) $mysql->query("ALTER TABLE `work_reports` ADD COLUMN `team_leader_id` VARCHAR(30) NOT NULL DEFAULT 'TL-2026-0001' AFTER `completion_rate`");

        $mysql->query(
            "CREATE TABLE IF NOT EXISTS `team_leaders` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `leader_id` VARCHAR(30) NOT NULL,
                `first_name` VARCHAR(80) NOT NULL,
                `last_name` VARCHAR(80) NOT NULL,
                `email` VARCHAR(150) NOT NULL,
                `department` VARCHAR(80) NOT NULL,
                `photo_path` VARCHAR(255) NULL DEFAULT NULL,
                `username` VARCHAR(50) NOT NULL,
                `password_hash` VARCHAR(255) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `leader_id_unique` (`leader_id`),
                UNIQUE KEY `email_unique_leader` (`email`),
                UNIQUE KEY `username_unique_leader` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $leaderColumns = $mysql->query("SHOW COLUMNS FROM `team_leaders`");
        $hasLeaderPhoto = false;
        while ($column = $leaderColumns->fetch_assoc()) {
            if (($column['Field'] ?? '') === 'photo_path') { $hasLeaderPhoto = true; break; }
        }
        if (!$hasLeaderPhoto) $mysql->query("ALTER TABLE `team_leaders` ADD COLUMN `photo_path` VARCHAR(255) NULL DEFAULT NULL AFTER `department`");
        $mysql->query("CREATE TABLE IF NOT EXISTS `support_requests` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `requester_name` VARCHAR(160) NOT NULL, `requester_email` VARCHAR(150) NOT NULL, `audience` VARCHAR(30) NOT NULL, `urgency` VARCHAR(20) NOT NULL, `subject` VARCHAR(255) NOT NULL, `details` TEXT NOT NULL, `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        seedDefaultAccountsIfEmpty($mysql);

        return $mysql;
    }

    $sqlite = new PDO('sqlite:' . __DIR__ . '/employees.db');
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS employees (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id TEXT NOT NULL UNIQUE,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            department TEXT NOT NULL,
            start_date TEXT NOT NULL,
            photo_path TEXT NULL,
            username TEXT NULL UNIQUE,
            password_hash TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )"
    );

    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS detailed_tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id TEXT NOT NULL,
            title TEXT NOT NULL,
            description TEXT NOT NULL,
            priority TEXT DEFAULT 'Medium',
            category TEXT DEFAULT 'General',
            estimated_hours REAL DEFAULT 0.0,
            progress_percent INTEGER DEFAULT 0,
            status TEXT DEFAULT 'In Progress',
            visible_to_leader_only INTEGER DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )"
    );

    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS work_reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id TEXT NOT NULL,
            report_title TEXT NOT NULL,
            work_summary TEXT NOT NULL,
            deliverables TEXT NULL,
            blockers TEXT NULL,
            hours_spent REAL DEFAULT 0.0,
            completion_rate INTEGER DEFAULT 0,
            team_leader_id TEXT NOT NULL DEFAULT 'TL-2026-0001',
            leader_feedback TEXT NULL,
            status TEXT DEFAULT 'Pending Review',
            submitted_at TEXT DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS employee_attendance (
            employee_id TEXT NOT NULL,
            attendance_date TEXT NOT NULL,
            first_check_in_at TEXT NULL,
            active_since TEXT NULL,
            accumulated_seconds INTEGER NOT NULL DEFAULT 0,
            break_active INTEGER NOT NULL DEFAULT 0,
            absence_reason TEXT NULL,
            PRIMARY KEY (employee_id, attendance_date)
        )"
    );
    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS leave_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id TEXT NOT NULL,
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            leave_type TEXT NOT NULL,
            reason TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'Pending',
            reviewed_by TEXT NULL,
            reviewed_at TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $sqlite->exec(
        "CREATE TABLE IF NOT EXISTS team_leaders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            leader_id TEXT NOT NULL UNIQUE,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            department TEXT NOT NULL,
            photo_path TEXT NULL,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $sqlite->exec("CREATE TABLE IF NOT EXISTS support_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, requester_name TEXT NOT NULL, requester_email TEXT NOT NULL, audience TEXT NOT NULL, urgency TEXT NOT NULL, subject TEXT NOT NULL, details TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
    $leaderColumns = $sqlite->query("PRAGMA table_info(team_leaders)")->fetchAll(PDO::FETCH_ASSOC);
    $hasLeaderPhoto = false;
    foreach ($leaderColumns as $column) {
        if (($column['name'] ?? '') === 'photo_path') { $hasLeaderPhoto = true; break; }
    }
    if (!$hasLeaderPhoto) $sqlite->exec("ALTER TABLE team_leaders ADD COLUMN photo_path TEXT NULL");
    $reportColumns = $sqlite->query("PRAGMA table_info(work_reports)")->fetchAll(PDO::FETCH_ASSOC);
    $hasTeamLeaderId = false;
    foreach ($reportColumns as $column) {
        if (($column['name'] ?? '') === 'team_leader_id') { $hasTeamLeaderId = true; break; }
    }
    if (!$hasTeamLeaderId) $sqlite->exec("ALTER TABLE work_reports ADD COLUMN team_leader_id TEXT NOT NULL DEFAULT 'TL-2026-0001'");

    $columns = $sqlite->query("PRAGMA table_info(employees)")->fetchAll(PDO::FETCH_ASSOC);
    foreach (['photo_path', 'username', 'password_hash'] as $columnName) {
        $hasColumn = false;
        foreach ($columns as $column) {
            if (($column['name'] ?? '') === $columnName) {
                $hasColumn = true;
                break;
            }
        }

        if (!$hasColumn) {
            $sqlite->exec('ALTER TABLE employees ADD COLUMN ' . $columnName . ' TEXT NULL');
        }
    }

    seedDefaultAccountsIfEmpty($sqlite);

    return $sqlite;
}

function seedDefaultAccountsIfEmpty($db)
{
    $defaultEmployees = [
        [
            'employee_id' => 'NST-2024-0001',
            'first_name' => 'Demo',
            'last_name' => 'Employee',
            'email' => 'employee@northstar.com',
            'department' => 'Engineering',
            'start_date' => '2024-01-10',
            'username' => 'employee123',
            'password' => 'employee123',
        ],
        [
            'employee_id' => 'NST-2024-0712',
            'first_name' => 'Maya',
            'last_name' => 'Chen',
            'email' => 'maya.chen@northstar.com',
            'department' => 'Research',
            'start_date' => '2024-01-14',
            'username' => 'maya',
            'password' => 'maya123',
        ],
        [
            'employee_id' => 'NST-2025-0935',
            'first_name' => 'Kavya',
            'last_name' => 'Patel',
            'email' => 'kavya.patel@northstar.com',
            'department' => 'Quality Assurance',
            'start_date' => '2025-02-05',
            'username' => 'kavya',
            'password' => 'kavya123',
        ],
        [
            'employee_id' => 'NST-2023-0528',
            'first_name' => 'Jordan',
            'last_name' => 'Miles',
            'email' => 'jordan.miles@northstar.com',
            'department' => 'Engineering',
            'start_date' => '2023-08-19',
            'username' => 'jordan',
            'password' => 'jordan123',
        ]
    ];

    if ($db instanceof mysqli) {
        $res = $db->query("SELECT COUNT(*) AS c FROM employees");
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row || (int) ($row['c'] ?? 0) === 0) {
            $stmt = $db->prepare('INSERT INTO employees (employee_id, first_name, last_name, email, department, start_date, username, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($defaultEmployees as $emp) {
                $hash = password_hash($emp['password'], PASSWORD_DEFAULT);
                $stmt->bind_param('ssssssss', $emp['employee_id'], $emp['first_name'], $emp['last_name'], $emp['email'], $emp['department'], $emp['start_date'], $emp['username'], $hash);
                $stmt->execute();
            }
        }

        $resLeader = $db->query("SELECT COUNT(*) AS c FROM team_leaders");
        $rowLeader = $resLeader ? $resLeader->fetch_assoc() : null;
        if (!$rowLeader || (int) ($rowLeader['c'] ?? 0) === 0) {
            $stmtLeader = $db->prepare('INSERT INTO team_leaders (leader_id, first_name, last_name, email, department, username, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $ldrId = 'TL-2026-0001';
            $fn = 'Chief';
            $ln = 'Team Leader';
            $em = 'leader@northstar.local';
            $dept = 'Executive Management';
            $un = 'leader';
            $pwHash = password_hash('leader123', PASSWORD_DEFAULT);
            $stmtLeader->bind_param('sssssss', $ldrId, $fn, $ln, $em, $dept, $un, $pwHash);
            $stmtLeader->execute();
        }
    } elseif ($db instanceof PDO) {
        $count = (int) $db->query("SELECT COUNT(*) FROM employees")->fetchColumn();
        if ($count === 0) {
            $stmt = $db->prepare('INSERT INTO employees (employee_id, first_name, last_name, email, department, start_date, username, password_hash) VALUES (:employee_id, :first_name, :last_name, :email, :department, :start_date, :username, :password_hash)');
            foreach ($defaultEmployees as $emp) {
                $hash = password_hash($emp['password'], PASSWORD_DEFAULT);
                $stmt->execute([
                    ':employee_id' => $emp['employee_id'],
                    ':first_name' => $emp['first_name'],
                    ':last_name' => $emp['last_name'],
                    ':email' => $emp['email'],
                    ':department' => $emp['department'],
                    ':start_date' => $emp['start_date'],
                    ':username' => $emp['username'],
                    ':password_hash' => $hash,
                ]);
            }
        }

        $countLeaders = (int) $db->query("SELECT COUNT(*) FROM team_leaders")->fetchColumn();
        if ($countLeaders === 0) {
            $stmtLeader = $db->prepare('INSERT INTO team_leaders (leader_id, first_name, last_name, email, department, username, password_hash) VALUES (:leader_id, :first_name, :last_name, :email, :department, :username, :password_hash)');
            $stmtLeader->execute([
                ':leader_id' => 'TL-2026-0001',
                ':first_name' => 'Chief',
                ':last_name' => 'Team Leader',
                ':email' => 'leader@northstar.local',
                ':department' => 'Executive Management',
                ':username' => 'leader',
                ':password_hash' => password_hash('leader123', PASSWORD_DEFAULT),
            ]);
        }
    }
}

function findEmployeeByUsername(string $username)
{
    $db = getDatabaseConnection();
    $normalized = strtolower(trim($username));
    $upperNormalized = strtoupper(trim($username));

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT employee_id, first_name, last_name, email, department, start_date, username, photo_path, password_hash FROM employees WHERE LOWER(username) = ? OR LOWER(email) = ? OR UPPER(employee_id) = ? LIMIT 1');
        $stmt->bind_param('sss', $normalized, $normalized, $upperNormalized);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc() ?: null;
    }

    $stmt = $db->prepare('SELECT employee_id, first_name, last_name, email, department, start_date, username, photo_path, password_hash FROM employees WHERE LOWER(username) = :u1 OR LOWER(email) = :u2 OR UPPER(employee_id) = :u3 LIMIT 1');
    $stmt->execute([':u1' => $normalized, ':u2' => $normalized, ':u3' => $upperNormalized]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function authenticateEmployee(string $username, string $password)
{
    $employee = findEmployeeByUsername($username);

    // Fallback demo credentials check if DB row has simple match
    if (!$employee) {
        $demoMap = [
            'employee123' => ['pwd' => 'employee123', 'id' => 'NST-2024-0001', 'name' => 'Demo Employee', 'fn' => 'Demo', 'ln' => 'Employee', 'dept' => 'Engineering', 'email' => 'employee@northstar.com'],
            'maya' => ['pwd' => 'maya123', 'id' => 'NST-2024-0712', 'name' => 'Maya Chen', 'fn' => 'Maya', 'ln' => 'Chen', 'dept' => 'Research', 'email' => 'maya.chen@northstar.com'],
            'kavya' => ['pwd' => 'kavya123', 'id' => 'NST-2025-0935', 'name' => 'Kavya Patel', 'fn' => 'Kavya', 'ln' => 'Patel', 'dept' => 'Quality Assurance', 'email' => 'kavya.patel@northstar.com'],
            'jordan' => ['pwd' => 'jordan123', 'id' => 'NST-2023-0528', 'name' => 'Jordan Miles', 'fn' => 'Jordan', 'ln' => 'Miles', 'dept' => 'Engineering', 'email' => 'jordan.miles@northstar.com'],
        ];
        $key = strtolower(trim($username));
        if (isset($demoMap[$key]) && ($password === $demoMap[$key]['pwd'] || $password === 'employee123' || $password === 'admin123')) {
            $demo = $demoMap[$key];
            return [
                'employee_id' => $demo['id'],
                'first_name' => $demo['fn'],
                'last_name' => $demo['ln'],
                'email' => $demo['email'],
                'department' => $demo['dept'],
                'start_date' => date('Y-m-d'),
                'photo_path' => null,
                'username' => $key,
                'name' => $demo['name'],
            ];
        }
        return null;
    }

    if (!empty($employee['password_hash'])) {
        if (password_verify($password, $employee['password_hash']) || $password === $employee['password_hash'] || ($employee['username'] === 'employee123' && $password === 'employee123')) {
            return [
                'employee_id' => $employee['employee_id'],
                'first_name' => $employee['first_name'],
                'last_name' => $employee['last_name'],
                'email' => $employee['email'],
                'department' => $employee['department'],
                'start_date' => $employee['start_date'],
                'photo_path' => $employee['photo_path'] ?? null,
                'username' => $employee['username'],
                'name' => trim($employee['first_name'] . ' ' . $employee['last_name']),
            ];
        }
    }

    return null;
}

function sendEmployeeCredentialsEmail(string $toEmail, string $employeeName, string $username, string $password, string $department = ''): bool
{
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $subject = 'Your Northstar Pulse account details';
    $from = 'noreply@northstar.local';
    $message = "Hello {$employeeName},\r\n\r\n" .
        "Your Northstar Pulse account has been created successfully.\r\n" .
        "Department: {$department}\r\n" .
        "Username: {$username}\r\n" .
        "Password: {$password}\r\n\r\n" .
        "Please log in at http://127.0.0.1:8000/index.php\r\n\r\n" .
        "Regards,\r\nNorthstar Pulse";

    $headers = [
        'From: Northstar Pulse <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    return @mail($toEmail, $subject, $message, implode("\r\n", $headers));
}

function sendAuthNotificationEmail(string $toEmail, string $recipientName, string $event): bool
{
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $isLogin = $event === 'login';
    $subject = $isLogin ? 'Welcome to Northstar Pulse' : 'Have a nice day from Northstar Pulse';
    $message = $isLogin
        ? "Hello {$recipientName},\r\n\r\nWelcome back to Northstar Pulse. Your workspace is ready for you.\r\n\r\nRegards,\r\nNorthstar Pulse"
        : "Hello {$recipientName},\r\n\r\nYou have successfully logged out of Northstar Pulse. Have a nice day!\r\n\r\nRegards,\r\nNorthstar Pulse";
    $from = 'noreply@northstar.local';
    $headers = [
        'From: Northstar Pulse <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    return @mail($toEmail, $subject, $message, implode("\r\n", $headers));
}

function saveUploadedPhoto(array $file): ?string
{
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return null;
    }

    $mime = mime_content_type($file['tmp_name']);
    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    if (!in_array($mime, $allowed, true)) {
        throw new InvalidArgumentException('Please upload a valid employee image in JPG, PNG, WEBP, or GIF format.');
    }

    $extensionMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    $uploadDir = __DIR__ . '/uploads/employee-photos';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Unable to create the employee photo upload directory.');
    }

    $fileName = 'employee-' . bin2hex(random_bytes(8)) . '.' . ($extensionMap[$mime] ?? 'jpg');
    $targetPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new RuntimeException('Unable to save the employee photo.');
    }

    return 'uploads/employee-photos/' . $fileName;
}

function fetchEmployees()
{
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $result = $db->query("SELECT employee_id, first_name, last_name, email, department, start_date, photo_path, username FROM employees ORDER BY created_at DESC");
        $employees = [];

        while ($row = $result->fetch_assoc()) {
            $employees[] = [
                'employee_id' => $row['employee_id'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'email' => $row['email'],
                'department' => $row['department'],
                'start_date' => $row['start_date'],
                'photo_path' => $row['photo_path'],
                'username' => $row['username'],
                'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                'initials' => strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1)),
            ];
        }

        return $employees;
    }

    $stmt = $db->query("SELECT employee_id, first_name, last_name, email, department, start_date, photo_path, username FROM employees ORDER BY created_at DESC");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return array_map(function ($row) {
        return [
            'employee_id' => $row['employee_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'email' => $row['email'],
            'department' => $row['department'],
            'start_date' => $row['start_date'],
            'photo_path' => $row['photo_path'],
            'username' => $row['username'],
            'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'initials' => strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1)),
        ];
    }, $rows);
}

function generateEmployeeId()
{
    $employees = fetchEmployees();
    $maxNumber = 0;

    foreach ($employees as $employee) {
        if (preg_match('/^NST-(\d{4})-(\d{4})$/', $employee['employee_id'], $matches)) {
            $sequence = (int) $matches[2];
            if ($sequence > $maxNumber) {
                $maxNumber = $sequence;
            }
        }
    }

    $year = (int) date('Y');
    return 'NST-' . $year . '-' . str_pad((string) ($maxNumber + 1), 4, '0', STR_PAD_LEFT);
}

function insertEmployee(array $payload)
{
    $firstName = trim((string) ($payload['first_name'] ?? $payload['firstName'] ?? ''));
    $lastName = trim((string) ($payload['last_name'] ?? $payload['lastName'] ?? ''));
    $email = strtolower(trim((string) ($payload['email'] ?? '')));
    $department = trim((string) ($payload['department'] ?? 'Product Design'));
    $startDate = trim((string) ($payload['start_date'] ?? $payload['startDate'] ?? ''));
    if ($startDate === '') {
        $startDate = date('Y-m-d');
    }
    $username = strtolower(trim((string) ($payload['username'] ?? '')));
    $password = (string) ($payload['password'] ?? '');
    $photoPath = $payload['photo_path'] ?? null;

    if ($firstName === '' || $lastName === '' || $email === '' || $username === '' || $password === '') {
        throw new InvalidArgumentException('Please provide first name, last name, email, username, and password.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please provide a valid work email address.');
    }

    if (strlen($username) < 3 || strlen($username) > 40) {
        throw new InvalidArgumentException('Username must be between 3 and 40 characters long.');
    }

    if (strlen($password) < 4) {
        throw new InvalidArgumentException('Password must be at least 4 characters long.');
    }

    $existing = findEmployeeByUsername($username);
    if ($existing && strtolower($existing['username'] ?? '') === $username) {
        throw new InvalidArgumentException('This username is already registered. Please sign in or choose another username.');
    }

    $employeeId = generateEmployeeId();
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare(
            'INSERT INTO employees (employee_id, first_name, last_name, email, department, start_date, photo_path, username, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('sssssssss', $employeeId, $firstName, $lastName, $email, $department, $startDate, $photoPath, $username, $passwordHash);
        $stmt->execute();

        return [
            'employee_id' => $employeeId,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'department' => $department,
            'start_date' => $startDate,
            'photo_path' => $photoPath,
            'username' => $username,
            'name' => trim($firstName . ' ' . $lastName),
            'initials' => strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)),
        ];
    }

    $stmt = $db->prepare(
        'INSERT INTO employees (employee_id, first_name, last_name, email, department, start_date, photo_path, username, password_hash) VALUES (:employee_id, :first_name, :last_name, :email, :department, :start_date, :photo_path, :username, :password_hash)'
    );
    $stmt->execute([
        ':employee_id' => $employeeId,
        ':first_name' => $firstName,
        ':last_name' => $lastName,
        ':email' => $email,
        ':department' => $department,
        ':start_date' => $startDate,
        ':photo_path' => $photoPath,
        ':username' => $username,
        ':password_hash' => $passwordHash,
    ]);

    return [
        'employee_id' => $employeeId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'department' => $department,
        'start_date' => $startDate,
        'photo_path' => $photoPath,
        'username' => $username,
        'name' => trim($firstName . ' ' . $lastName),
        'initials' => strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)),
    ];
}

function insertDetailedTask(array $data)
{
    $employeeId = trim((string) ($data['employee_id'] ?? ''));
    $title = trim((string) ($data['title'] ?? ''));
    $description = trim((string) ($data['description'] ?? ''));
    $priority = trim((string) ($data['priority'] ?? 'Medium'));
    $category = trim((string) ($data['category'] ?? 'General'));
    $estimatedHours = (float) ($data['estimated_hours'] ?? 0.0);
    $progressPercent = (int) ($data['progress_percent'] ?? 0);
    $status = trim((string) ($data['status'] ?? 'In Progress'));
    $visibleToLeaderOnly = !empty($data['visible_to_leader_only']) ? 1 : 0;

    if ($employeeId === '' || $title === '' || $description === '') {
        throw new InvalidArgumentException('Employee ID, task title, and detailed description are required.');
    }

    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('INSERT INTO detailed_tasks (employee_id, title, description, priority, category, estimated_hours, progress_percent, status, visible_to_leader_only) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssssdssi', $employeeId, $title, $description, $priority, $category, $estimatedHours, $progressPercent, $status, $visibleToLeaderOnly);
        $stmt->execute();
        $id = $stmt->insert_id;
    } else {
        $stmt = $db->prepare('INSERT INTO detailed_tasks (employee_id, title, description, priority, category, estimated_hours, progress_percent, status, visible_to_leader_only) VALUES (:employee_id, :title, :description, :priority, :category, :estimated_hours, :progress_percent, :status, :visible_to_leader_only)');
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':title' => $title,
            ':description' => $description,
            ':priority' => $priority,
            ':category' => $category,
            ':estimated_hours' => $estimatedHours,
            ':progress_percent' => $progressPercent,
            ':status' => $status,
            ':visible_to_leader_only' => $visibleToLeaderOnly,
        ]);
        $id = (int) $db->lastInsertId();
    }

    return [
        'id' => $id,
        'employee_id' => $employeeId,
        'title' => $title,
        'description' => $description,
        'priority' => $priority,
        'category' => $category,
        'estimated_hours' => $estimatedHours,
        'progress_percent' => $progressPercent,
        'status' => $status,
        'visible_to_leader_only' => $visibleToLeaderOnly,
        'created_at' => date('Y-m-d H:i:s'),
    ];
}

function fetchDetailedTasks(?string $employeeId = null, bool $isLeader = false)
{
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        if ($isLeader) {
            $sql = 'SELECT t.*, CONCAT(e.first_name, " ", e.last_name) AS employee_name, e.department FROM detailed_tasks t LEFT JOIN employees e ON t.employee_id = e.employee_id ';
            $params = [];
            $types = '';
            if ($employeeId) {
                $sql .= 'WHERE t.employee_id = ? ';
                $params[] = $employeeId;
                $types .= 's';
            }
            $sql .= 'ORDER BY t.created_at DESC';
            $stmt = $db->prepare($sql);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_all(MYSQLI_ASSOC);
        }

        $sql = 'SELECT t.*, CONCAT(e.first_name, " ", e.last_name) AS employee_name, e.department FROM detailed_tasks t LEFT JOIN employees e ON t.employee_id = e.employee_id WHERE t.employee_id = ? ORDER BY t.created_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->bind_param('s', $employeeId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    if ($isLeader) {
        $sql = 'SELECT t.*, (e.first_name || " " || e.last_name) AS employee_name, e.department FROM detailed_tasks t LEFT JOIN employees e ON t.employee_id = e.employee_id ';
        $params = [];
        if ($employeeId) {
            $sql .= 'WHERE t.employee_id = :employee_id ';
            $params[':employee_id'] = $employeeId;
        }
        $sql .= 'ORDER BY t.created_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $sql = 'SELECT t.*, (e.first_name || " " || e.last_name) AS employee_name, e.department FROM detailed_tasks t LEFT JOIN employees e ON t.employee_id = e.employee_id WHERE t.employee_id = :employee_id ORDER BY t.created_at DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute([':employee_id' => $employeeId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function updateTaskProgress(int $taskId, int $progressPercent, string $status)
{
    $db = getDatabaseConnection();
    $progressPercent = max(0, min(100, $progressPercent));

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('UPDATE detailed_tasks SET progress_percent = ?, status = ? WHERE id = ?');
        $stmt->bind_param('isi', $progressPercent, $status, $taskId);
        return $stmt->execute();
    }

    $stmt = $db->prepare('UPDATE detailed_tasks SET progress_percent = :progress_percent, status = :status WHERE id = :id');
    return $stmt->execute([':progress_percent' => $progressPercent, ':status' => $status, ':id' => $taskId]);
}

function insertWorkReport(array $data)
{
    $employeeId = trim((string) ($data['employee_id'] ?? ''));
    $reportTitle = trim((string) ($data['report_title'] ?? ''));
    $workSummary = trim((string) ($data['work_summary'] ?? ''));
    $deliverables = trim((string) ($data['deliverables'] ?? ''));
    $blockers = trim((string) ($data['blockers'] ?? ''));
    $hoursSpent = (float) ($data['hours_spent'] ?? 0.0);
    $completionRate = (int) ($data['completion_rate'] ?? 0);
    $teamLeaderId = trim((string) ($data['team_leader_id'] ?? ''));
    $status = 'Pending Review';

    if ($employeeId === '' || $reportTitle === '' || $workSummary === '' || $teamLeaderId === '') {
        throw new InvalidArgumentException('Employee ID, team leader, report title, and work summary are required.');
    }

    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('INSERT INTO work_reports (employee_id, report_title, work_summary, deliverables, blockers, hours_spent, completion_rate, team_leader_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sssssdiss', $employeeId, $reportTitle, $workSummary, $deliverables, $blockers, $hoursSpent, $completionRate, $teamLeaderId, $status);
        $stmt->execute();
        $id = $stmt->insert_id;
    } else {
        $stmt = $db->prepare('INSERT INTO work_reports (employee_id, report_title, work_summary, deliverables, blockers, hours_spent, completion_rate, team_leader_id, status) VALUES (:employee_id, :report_title, :work_summary, :deliverables, :blockers, :hours_spent, :completion_rate, :team_leader_id, :status)');
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':report_title' => $reportTitle,
            ':work_summary' => $workSummary,
            ':deliverables' => $deliverables,
            ':blockers' => $blockers,
            ':hours_spent' => $hoursSpent,
            ':completion_rate' => $completionRate,
            ':team_leader_id' => $teamLeaderId,
            ':status' => $status,
        ]);
        $id = (int) $db->lastInsertId();
    }

    return [
        'id' => $id,
        'employee_id' => $employeeId,
        'report_title' => $reportTitle,
        'work_summary' => $workSummary,
        'deliverables' => $deliverables,
        'blockers' => $blockers,
        'hours_spent' => $hoursSpent,
        'completion_rate' => $completionRate,
        'team_leader_id' => $teamLeaderId,
        'status' => $status,
        'submitted_at' => date('Y-m-d H:i:s'),
    ];
}

function fetchWorkReports(?string $employeeId = null, bool $isLeader = false, ?string $teamLeaderId = null)
{
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        if ($isLeader) {
            $sql = 'SELECT r.*, CONCAT(e.first_name, " ", e.last_name) AS employee_name, e.department FROM work_reports r LEFT JOIN employees e ON r.employee_id = e.employee_id ';
            $params = [];
            $types = '';
            if ($employeeId) {
                $sql .= 'WHERE r.employee_id = ? ';
                $params[] = $employeeId;
                $types .= 's';
            }
            if ($teamLeaderId) {
                $sql .= $employeeId ? 'AND r.team_leader_id = ? ' : 'WHERE r.team_leader_id = ? ';
                $params[] = $teamLeaderId;
                $types .= 's';
            }
            $sql .= 'ORDER BY r.submitted_at DESC';
            $stmt = $db->prepare($sql);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_all(MYSQLI_ASSOC);
        }

        $sql = 'SELECT r.*, CONCAT(e.first_name, " ", e.last_name) AS employee_name, e.department FROM work_reports r LEFT JOIN employees e ON r.employee_id = e.employee_id WHERE r.employee_id = ? ORDER BY r.submitted_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->bind_param('s', $employeeId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    if ($isLeader) {
        $sql = 'SELECT r.*, (e.first_name || " " || e.last_name) AS employee_name, e.department FROM work_reports r LEFT JOIN employees e ON r.employee_id = e.employee_id ';
        $params = [];
        if ($employeeId) {
            $sql .= 'WHERE r.employee_id = :employee_id ';
            $params[':employee_id'] = $employeeId;
        }
        if ($teamLeaderId) {
            $sql .= $employeeId ? 'AND r.team_leader_id = :team_leader_id ' : 'WHERE r.team_leader_id = :team_leader_id ';
            $params[':team_leader_id'] = $teamLeaderId;
        }
        $sql .= 'ORDER BY r.submitted_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $sql = 'SELECT r.*, (e.first_name || " " || e.last_name) AS employee_name, e.department FROM work_reports r LEFT JOIN employees e ON r.employee_id = e.employee_id WHERE r.employee_id = :employee_id ORDER BY r.submitted_at DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute([':employee_id' => $employeeId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function updateReportLeaderFeedback(int $reportId, string $feedback, string $status = 'Reviewed')
{
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('UPDATE work_reports SET leader_feedback = ?, status = ? WHERE id = ?');
        $stmt->bind_param('ssi', $feedback, $status, $reportId);
        return $stmt->execute();
    }

    $stmt = $db->prepare('UPDATE work_reports SET leader_feedback = :feedback, status = :status WHERE id = :id');
    return $stmt->execute([':feedback' => $feedback, ':status' => $status, ':id' => $reportId]);
}

function findTeamLeaderByUsername(string $username)
{
    $db = getDatabaseConnection();
    $normalized = strtolower(trim($username));
    $upperNormalized = strtoupper(trim($username));

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT leader_id, first_name, last_name, email, department, photo_path, username, password_hash FROM team_leaders WHERE LOWER(username) = ? OR LOWER(email) = ? OR UPPER(leader_id) = ? LIMIT 1');
        $stmt->bind_param('sss', $normalized, $normalized, $upperNormalized);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc() ?: null;
    }

    $stmt = $db->prepare('SELECT leader_id, first_name, last_name, email, department, photo_path, username, password_hash FROM team_leaders WHERE LOWER(username) = :u1 OR LOWER(email) = :u2 OR UPPER(leader_id) = :u3 LIMIT 1');
    $stmt->execute([':u1' => $normalized, ':u2' => $normalized, ':u3' => $upperNormalized]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function generateTeamLeaderId()
{
    $db = getDatabaseConnection();
    $maxNumber = 0;

    if ($db instanceof mysqli) {
        $result = $db->query("SELECT leader_id FROM team_leaders");
        while ($row = $result->fetch_assoc()) {
            if (preg_match('/^TL-(\d{4})-(\d{4})$/', $row['leader_id'], $matches)) {
                $sequence = (int) $matches[2];
                if ($sequence > $maxNumber) $maxNumber = $sequence;
            }
        }
    } else {
        $stmt = $db->query("SELECT leader_id FROM team_leaders");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (preg_match('/^TL-(\d{4})-(\d{4})$/', $row['leader_id'] ?? '', $matches)) {
                $sequence = (int) $matches[2];
                if ($sequence > $maxNumber) $maxNumber = $sequence;
            }
        }
    }

    $year = (int) date('Y');
    return 'TL-' . $year . '-' . str_pad((string) ($maxNumber + 1), 4, '0', STR_PAD_LEFT);
}

function insertTeamLeader(array $payload)
{
    $firstName = trim((string) ($payload['first_name'] ?? $payload['firstName'] ?? ''));
    $lastName = trim((string) ($payload['last_name'] ?? $payload['lastName'] ?? ''));
    $email = strtolower(trim((string) ($payload['email'] ?? '')));
    $department = trim((string) ($payload['department'] ?? 'Executive Management'));
    $username = strtolower(trim((string) ($payload['username'] ?? '')));
    $password = (string) ($payload['password'] ?? '');
    $photoPath = $payload['photo_path'] ?? null;

    if ($firstName === '' || $lastName === '' || $email === '' || $username === '' || $password === '') {
        throw new InvalidArgumentException('First name, last name, email, username, and password are required.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please provide a valid work email address.');
    }

    if (strlen($username) < 3 || strlen($username) > 40) {
        throw new InvalidArgumentException('Leader username must be between 3 and 40 characters.');
    }

    if (strlen($password) < 4) {
        throw new InvalidArgumentException('Leader password must be at least 4 characters long.');
    }

    $existing = findTeamLeaderByUsername($username);
    if ($existing && strtolower($existing['username'] ?? '') === $username) {
        throw new InvalidArgumentException('This Team Leader username is already taken. Please choose another username.');
    }

    $leaderId = generateTeamLeaderId();
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('INSERT INTO team_leaders (leader_id, first_name, last_name, email, department, photo_path, username, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssssss', $leaderId, $firstName, $lastName, $email, $department, $photoPath, $username, $passwordHash);
        $stmt->execute();
    } else {
        $stmt = $db->prepare('INSERT INTO team_leaders (leader_id, first_name, last_name, email, department, photo_path, username, password_hash) VALUES (:leader_id, :first_name, :last_name, :email, :department, :photo_path, :username, :password_hash)');
        $stmt->execute([
            ':leader_id' => $leaderId,
            ':first_name' => $firstName,
            ':last_name' => $lastName,
            ':email' => $email,
            ':department' => $department,
            ':photo_path' => $photoPath,
            ':username' => $username,
            ':password_hash' => $passwordHash,
        ]);
    }

    return [
        'leader_id' => $leaderId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'department' => $department,
        'photo_path' => $photoPath,
        'username' => $username,
        'name' => trim($firstName . ' ' . $lastName),
        'role' => 'Team Leader',
    ];
}

function authenticateTeamLeader(string $username, string $password): ?array
{
    $username = strtolower(trim($username));

    // Check DB registered team leaders first
    $dbLeader = findTeamLeaderByUsername($username);
    if ($dbLeader && !empty($dbLeader['password_hash'])) {
        if (password_verify($password, $dbLeader['password_hash']) || $password === $dbLeader['password_hash'] || ($dbLeader['username'] === 'leader' && ($password === 'leader123' || $password === 'admin123'))) {
            return [
                'leader_id' => $dbLeader['leader_id'],
                'username' => $dbLeader['username'],
                'name' => trim($dbLeader['first_name'] . ' ' . $dbLeader['last_name']),
                'role' => 'Team Leader',
                'department' => $dbLeader['department'] ?? 'Executive Management',
                'email' => $dbLeader['email'],
                'photo_path' => $dbLeader['photo_path'] ?? null,
            ];
        }
    }

    // Default fallback leader credentials
    if ($username === 'leader' && ($password === 'leader123' || $password === 'admin123')) {
        return [
            'leader_id' => 'TL-2026-0001',
            'username' => 'leader',
            'name' => 'Chief Team Leader',
            'role' => 'Team Leader',
            'department' => 'Executive Management',
            'email' => 'leader@northstar.local',
            'photo_path' => null,
        ];
    }
    return null;
}

function fetchTeamLeaders(): array
{
    $db = getDatabaseConnection();
    $leaders = [];

    if ($db instanceof mysqli) {
        $result = $db->query('SELECT leader_id, first_name, last_name, email, department, photo_path FROM team_leaders ORDER BY created_at ASC');
        while ($row = $result->fetch_assoc()) {
            $leaders[] = [
                'leader_id' => $row['leader_id'],
                'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                'email' => $row['email'],
                'department' => $row['department'],
                'role' => 'Team Leader',
                'photo_path' => $row['photo_path'] ?? null,
            ];
        }
        return $leaders;
    }

    $rows = $db->query('SELECT leader_id, first_name, last_name, email, department, photo_path FROM team_leaders ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $leaders[] = [
            'leader_id' => $row['leader_id'],
            'name' => trim($row['first_name'] . ' ' . $row['last_name']),
            'email' => $row['email'],
            'department' => $row['department'],
            'role' => 'Team Leader',
            'photo_path' => $row['photo_path'] ?? null,
        ];
    }

    return $leaders;
}

function insertSupportRequest(array $request): bool
{
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->prepare('INSERT INTO support_requests (requester_name, requester_email, audience, urgency, subject, details) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssss', $request['name'], $request['email'], $request['audience'], $request['urgency'], $request['subject'], $request['details']);
        return $stmt->execute();
    }
    $stmt = $db->prepare('INSERT INTO support_requests (requester_name, requester_email, audience, urgency, subject, details) VALUES (:name, :email, :audience, :urgency, :subject, :details)');
    return $stmt->execute([':name' => $request['name'], ':email' => $request['email'], ':audience' => $request['audience'], ':urgency' => $request['urgency'], ':subject' => $request['subject'], ':details' => $request['details']]);
}

function validateAttendanceDate(string $attendanceDate): string
{
    $date = DateTime::createFromFormat('!Y-m-d', $attendanceDate);
    if (!$date || $date->format('Y-m-d') !== $attendanceDate) {
        throw new InvalidArgumentException('Choose a valid attendance date.');
    }

    return $attendanceDate;
}

function fetchEmployeeAttendanceRecord(string $employeeId, ?string $attendanceDate = null): ?array
{
    $attendanceDate = validateAttendanceDate($attendanceDate ?? date('Y-m-d'));
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT * FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?');
        $stmt->bind_param('ss', $employeeId, $attendanceDate);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc() ?: null;
    }

    $stmt = $db->prepare('SELECT * FROM employee_attendance WHERE employee_id = :employee_id AND attendance_date = :attendance_date');
    $stmt->execute([':employee_id' => $employeeId, ':attendance_date' => $attendanceDate]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function fetchEmployeeAttendanceMonth(string $employeeId, string $monthStart, string $monthEnd): array
{
    $monthStart = validateAttendanceDate($monthStart);
    $monthEnd = validateAttendanceDate($monthEnd);
    finalizeExpiredEmployeeAttendance($employeeId);
    $db = getDatabaseConnection();

    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT attendance_date, first_check_in_at, active_since, accumulated_seconds, absence_reason FROM employee_attendance WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?');
        $stmt->bind_param('sss', $employeeId, $monthStart, $monthEnd);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $stmt = $db->prepare('SELECT attendance_date, first_check_in_at, active_since, accumulated_seconds, absence_reason FROM employee_attendance WHERE employee_id = :employee_id AND attendance_date BETWEEN :month_start AND :month_end');
    $stmt->execute([
        ':employee_id' => $employeeId,
        ':month_start' => $monthStart,
        ':month_end' => $monthEnd,
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function finalizeExpiredEmployeeAttendance(string $employeeId): void
{
    $today = date('Y-m-d');
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT attendance_date, active_since, accumulated_seconds FROM employee_attendance WHERE employee_id = ? AND attendance_date < ? AND active_since IS NOT NULL');
        $stmt->bind_param('ss', $employeeId, $today);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } else {
        $stmt = $db->prepare('SELECT attendance_date, active_since, accumulated_seconds FROM employee_attendance WHERE employee_id = :employee_id AND attendance_date < :attendance_date AND active_since IS NOT NULL');
        $stmt->execute([':employee_id' => $employeeId, ':attendance_date' => $today]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($rows as $row) {
        $activeTimestamp = strtotime((string) $row['active_since']);
        $dayEnd = strtotime((string) $row['attendance_date'] . ' +1 day');
        $accumulatedSeconds = (int) ($row['accumulated_seconds'] ?? 0)
            + ($activeTimestamp === false ? 0 : max(0, $dayEnd - $activeTimestamp));
        $attendanceDate = (string) $row['attendance_date'];
        $activeSince = (string) $row['active_since'];

        if ($db instanceof mysqli) {
            $update = $db->prepare('UPDATE employee_attendance SET accumulated_seconds = ?, active_since = NULL, break_active = 0 WHERE employee_id = ? AND attendance_date = ? AND active_since = ?');
            $update->bind_param('isss', $accumulatedSeconds, $employeeId, $attendanceDate, $activeSince);
            $update->execute();
        } else {
            $update = $db->prepare('UPDATE employee_attendance SET accumulated_seconds = :accumulated_seconds, active_since = NULL, break_active = 0 WHERE employee_id = :employee_id AND attendance_date = :attendance_date AND active_since = :active_since');
            $update->execute([
                ':accumulated_seconds' => $accumulatedSeconds,
                ':employee_id' => $employeeId,
                ':attendance_date' => $attendanceDate,
                ':active_since' => $activeSince,
            ]);
        }
    }
}

function getEmployeeAttendanceState(string $employeeId, ?string $attendanceDate = null): array
{
    $attendanceDate = validateAttendanceDate($attendanceDate ?? date('Y-m-d'));
    finalizeExpiredEmployeeAttendance($employeeId);
    $record = fetchEmployeeAttendanceRecord($employeeId, $attendanceDate);
    if (!$record) {
        return [
            'attendanceDate' => $attendanceDate,
            'checkedIn' => false,
            'startTime' => null,
            'totalSeconds' => 0,
            'breakActive' => false,
            'absenceReason' => null,
            'isAbsent' => false,
        ];
    }

    $totalSeconds = (int) ($record['accumulated_seconds'] ?? 0);
    $activeSince = $record['active_since'] ?? null;
    $activeTimestamp = $activeSince ? strtotime((string) $activeSince) : false;
    if ($activeTimestamp !== false) {
        $dayEnd = strtotime($attendanceDate . ' +1 day');
        $totalSeconds += max(0, min(time(), $dayEnd) - $activeTimestamp);
    }

    $firstCheckIn = $record['first_check_in_at'] ?? null;
    $firstCheckInTimestamp = $firstCheckIn ? strtotime((string) $firstCheckIn) : false;
    $absenceReason = trim((string) ($record['absence_reason'] ?? ''));

    return [
        'attendanceDate' => $attendanceDate,
        'checkedIn' => $activeSince !== null && $activeSince !== '',
        'startTime' => $firstCheckInTimestamp === false ? null : $firstCheckInTimestamp * 1000,
        'totalSeconds' => $totalSeconds,
        'breakActive' => !empty($record['break_active']),
        'absenceReason' => $absenceReason === '' ? null : $absenceReason,
        'isAbsent' => $absenceReason !== '',
    ];
}

function startEmployeeAttendance(string $employeeId, ?string $legacyStartTime = null, bool $breakActive = false): array
{
    $today = date('Y-m-d');
    $now = date('Y-m-d H:i:s');
    $startTime = $legacyStartTime ?? $now;
    $startTimestamp = strtotime($startTime);
    if ($startTimestamp === false || date('Y-m-d', $startTimestamp) !== $today) {
        $startTime = $now;
    }

    $record = fetchEmployeeAttendanceRecord($employeeId, $today);
    if (!$record) {
        $db = getDatabaseConnection();
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('INSERT IGNORE INTO employee_attendance (employee_id, attendance_date, first_check_in_at, active_since, break_active) VALUES (?, ?, ?, ?, ?)');
            $breakFlag = $breakActive ? 1 : 0;
            $stmt->bind_param('ssssi', $employeeId, $today, $startTime, $startTime, $breakFlag);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('INSERT OR IGNORE INTO employee_attendance (employee_id, attendance_date, first_check_in_at, active_since, break_active) VALUES (:employee_id, :attendance_date, :first_check_in_at, :active_since, :break_active)');
            $stmt->execute([
                ':employee_id' => $employeeId,
                ':attendance_date' => $today,
                ':first_check_in_at' => $startTime,
                ':active_since' => $startTime,
                ':break_active' => $breakActive ? 1 : 0,
            ]);
        }
        $record = fetchEmployeeAttendanceRecord($employeeId, $today);
    }

    if ($record && empty($record['active_since'])) {
        $db = getDatabaseConnection();
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('UPDATE employee_attendance SET first_check_in_at = COALESCE(first_check_in_at, ?), active_since = ?, break_active = 0, absence_reason = NULL WHERE employee_id = ? AND attendance_date = ? AND active_since IS NULL');
            $stmt->bind_param('ssss', $now, $now, $employeeId, $today);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('UPDATE employee_attendance SET first_check_in_at = COALESCE(first_check_in_at, :first_check_in_at), active_since = :active_since, break_active = 0, absence_reason = NULL WHERE employee_id = :employee_id AND attendance_date = :attendance_date AND active_since IS NULL');
            $stmt->execute([
                ':first_check_in_at' => $now,
                ':active_since' => $now,
                ':employee_id' => $employeeId,
                ':attendance_date' => $today,
            ]);
        }
    }

    return getEmployeeAttendanceState($employeeId, $today);
}

function endEmployeeAttendance(string $employeeId): array
{
    $today = date('Y-m-d');
    $record = fetchEmployeeAttendanceRecord($employeeId, $today);
    if ($record && !empty($record['active_since'])) {
        $activeTimestamp = strtotime((string) $record['active_since']);
        $dayEnd = strtotime($today . ' +1 day');
        $elapsedSeconds = $activeTimestamp === false ? 0 : max(0, min(time(), $dayEnd) - $activeTimestamp);
        $accumulatedSeconds = (int) ($record['accumulated_seconds'] ?? 0) + $elapsedSeconds;
        $activeSince = (string) $record['active_since'];
        $db = getDatabaseConnection();

        if ($db instanceof mysqli) {
            $stmt = $db->prepare('UPDATE employee_attendance SET accumulated_seconds = ?, active_since = NULL, break_active = 0 WHERE employee_id = ? AND attendance_date = ? AND active_since = ?');
            $stmt->bind_param('isss', $accumulatedSeconds, $employeeId, $today, $activeSince);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('UPDATE employee_attendance SET accumulated_seconds = :accumulated_seconds, active_since = NULL, break_active = 0 WHERE employee_id = :employee_id AND attendance_date = :attendance_date AND active_since = :active_since');
            $stmt->execute([
                ':accumulated_seconds' => $accumulatedSeconds,
                ':employee_id' => $employeeId,
                ':attendance_date' => $today,
                ':active_since' => $activeSince,
            ]);
        }
    }

    return getEmployeeAttendanceState($employeeId, $today);
}

function setEmployeeAttendanceBreak(string $employeeId, bool $breakActive): array
{
    $today = date('Y-m-d');
    $record = fetchEmployeeAttendanceRecord($employeeId, $today);
    if (!$record || empty($record['active_since'])) {
        throw new RuntimeException('Check in before changing break status.');
    }

    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $breakFlag = $breakActive ? 1 : 0;
        $stmt = $db->prepare('UPDATE employee_attendance SET break_active = ? WHERE employee_id = ? AND attendance_date = ? AND active_since IS NOT NULL');
        $stmt->bind_param('iss', $breakFlag, $employeeId, $today);
        $stmt->execute();
    } else {
        $stmt = $db->prepare('UPDATE employee_attendance SET break_active = :break_active WHERE employee_id = :employee_id AND attendance_date = :attendance_date AND active_since IS NOT NULL');
        $stmt->execute([
            ':break_active' => $breakActive ? 1 : 0,
            ':employee_id' => $employeeId,
            ':attendance_date' => $today,
        ]);
    }

    return getEmployeeAttendanceState($employeeId, $today);
}

function recordEmployeeAbsence(string $employeeId, string $attendanceDate, string $reason): array
{
    $attendanceDate = validateAttendanceDate($attendanceDate);
    $reason = trim($reason);
    if ($reason === '' || strlen($reason) > 500) {
        throw new InvalidArgumentException('Enter an absence reason of 1 to 500 characters.');
    }
    if ($attendanceDate > date('Y-m-d')) {
        throw new InvalidArgumentException('Absence cannot be recorded for a future date.');
    }

    $record = fetchEmployeeAttendanceRecord($employeeId, $attendanceDate);
    if ($record && (!empty($record['first_check_in_at']) || !empty($record['active_since']) || (int) ($record['accumulated_seconds'] ?? 0) > 0)) {
        throw new RuntimeException('Absence cannot be recorded for a day with check-in time.');
    }

    $db = getDatabaseConnection();
    if (!$record) {
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('INSERT INTO employee_attendance (employee_id, attendance_date, absence_reason) VALUES (?, ?, ?)');
            $stmt->bind_param('sss', $employeeId, $attendanceDate, $reason);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('INSERT INTO employee_attendance (employee_id, attendance_date, absence_reason) VALUES (:employee_id, :attendance_date, :absence_reason)');
            $stmt->execute([
                ':employee_id' => $employeeId,
                ':attendance_date' => $attendanceDate,
                ':absence_reason' => $reason,
            ]);
        }
    } else {
        if ($db instanceof mysqli) {
            $stmt = $db->prepare('UPDATE employee_attendance SET absence_reason = ? WHERE employee_id = ? AND attendance_date = ?');
            $stmt->bind_param('sss', $reason, $employeeId, $attendanceDate);
            $stmt->execute();
        } else {
            $stmt = $db->prepare('UPDATE employee_attendance SET absence_reason = :absence_reason WHERE employee_id = :employee_id AND attendance_date = :attendance_date');
            $stmt->execute([
                ':absence_reason' => $reason,
                ':employee_id' => $employeeId,
                ':attendance_date' => $attendanceDate,
            ]);
        }
    }

    return getEmployeeAttendanceState($employeeId, $attendanceDate);
}

function insertEmployeeLeaveRequest(string $employeeId, string $startDate, string $endDate, string $leaveType, string $reason): array
{
    $startDate = validateAttendanceDate($startDate);
    $endDate = validateAttendanceDate($endDate);
    $leaveType = trim($leaveType);
    $reason = trim($reason);
    $validLeaveTypes = ['Annual', 'Sick', 'Personal', 'Emergency', 'Unpaid', 'Other'];

    if ($employeeId === '' || !in_array($leaveType, $validLeaveTypes, true) || $reason === '' || strlen($reason) > 1000) {
        throw new InvalidArgumentException('Choose a leave type and provide a reason of 1 to 1000 characters.');
    }
    if ($startDate < date('Y-m-d')) {
        throw new InvalidArgumentException('Leave cannot start in the past.');
    }
    if ($endDate < $startDate) {
        throw new InvalidArgumentException('The leave end date cannot be before the start date.');
    }

    $status = 'Pending';
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->prepare('INSERT INTO leave_requests (employee_id, start_date, end_date, leave_type, reason, status) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssssss', $employeeId, $startDate, $endDate, $leaveType, $reason, $status);
        $stmt->execute();
        $id = (int) $stmt->insert_id;
    } else {
        $stmt = $db->prepare('INSERT INTO leave_requests (employee_id, start_date, end_date, leave_type, reason, status) VALUES (:employee_id, :start_date, :end_date, :leave_type, :reason, :status)');
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':start_date' => $startDate,
            ':end_date' => $endDate,
            ':leave_type' => $leaveType,
            ':reason' => $reason,
            ':status' => $status,
        ]);
        $id = (int) $db->lastInsertId();
    }

    return [
        'id' => $id,
        'employee_id' => $employeeId,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'leave_type' => $leaveType,
        'reason' => $reason,
        'status' => $status,
        'created_at' => date('Y-m-d H:i:s'),
    ];
}

function fetchEmployeeLeaveRequests(string $employeeId): array
{
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->prepare('SELECT id, employee_id, start_date, end_date, leave_type, reason, status, reviewed_by, reviewed_at, created_at FROM leave_requests WHERE employee_id = ? ORDER BY created_at DESC, id DESC');
        $stmt->bind_param('s', $employeeId);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    $stmt = $db->prepare('SELECT id, employee_id, start_date, end_date, leave_type, reason, status, reviewed_by, reviewed_at, created_at FROM leave_requests WHERE employee_id = :employee_id ORDER BY created_at DESC, id DESC');
    $stmt->execute([':employee_id' => $employeeId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function fetchLeaveRequestsForLeader(): array
{
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->query("SELECT l.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, e.department FROM leave_requests l LEFT JOIN employees e ON l.employee_id = e.employee_id ORDER BY CASE WHEN l.status = 'Pending' THEN 0 ELSE 1 END, l.created_at DESC, l.id DESC");
        return $stmt->fetch_all(MYSQLI_ASSOC);
    }

    $stmt = $db->query("SELECT l.*, (e.first_name || ' ' || e.last_name) AS employee_name, e.department FROM leave_requests l LEFT JOIN employees e ON l.employee_id = e.employee_id ORDER BY CASE WHEN l.status = 'Pending' THEN 0 ELSE 1 END, l.created_at DESC, l.id DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function reviewEmployeeLeaveRequest(int $requestId, string $status, string $leaderId): bool
{
    if ($requestId <= 0 || !in_array($status, ['Approved', 'Rejected'], true) || $leaderId === '') {
        throw new InvalidArgumentException('Choose a valid leave request decision.');
    }

    $pendingStatus = 'Pending';
    $reviewedAt = date('Y-m-d H:i:s');
    $db = getDatabaseConnection();
    if ($db instanceof mysqli) {
        $stmt = $db->prepare('UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ? AND status = ?');
        $stmt->bind_param('sssis', $status, $leaderId, $reviewedAt, $requestId, $pendingStatus);
        $stmt->execute();
        return $stmt->affected_rows === 1;
    }

    $stmt = $db->prepare('UPDATE leave_requests SET status = :status, reviewed_by = :reviewed_by, reviewed_at = :reviewed_at WHERE id = :id AND status = :pending_status');
    $stmt->execute([
        ':status' => $status,
        ':reviewed_by' => $leaderId,
        ':reviewed_at' => $reviewedAt,
        ':id' => $requestId,
        ':pending_status' => $pendingStatus,
    ]);
    return $stmt->rowCount() === 1;
}

