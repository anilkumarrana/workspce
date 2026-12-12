<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db.php';

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'employees';

        if ($action === 'status') {
            $employee = null;
            if (!empty($_SESSION['employee_id'])) {
                $employee = [
                    'employee_id' => $_SESSION['employee_id'],
                    'name' => $_SESSION['employee_name'] ?? '',
                    'department' => $_SESSION['employee_department'] ?? '',
                    'email' => $_SESSION['employee_email'] ?? '',
                ];
            }

            $isTeamLeader = !empty($_SESSION['is_team_leader']);
            $leader = $isTeamLeader ? [
                'leader_id' => $_SESSION['leader_id'] ?? 'TL-2026-0001',
                'username' => $_SESSION['leader_username'] ?? 'leader',
                'name' => $_SESSION['leader_name'] ?? 'Chief Team Leader',
                'role' => 'Team Leader',
                'department' => $_SESSION['leader_department'] ?? 'Executive Management',
            ] : null;

            $hasEmployee = !empty($_SESSION['employee_id']);
            $loggedIn = $hasEmployee || $isTeamLeader;
            $attendance = [
                'attendanceDate' => date('Y-m-d'),
                'checkedIn' => false,
                'startTime' => null,
                'totalSeconds' => 0,
                'breakActive' => false,
                'absenceReason' => null,
                'isAbsent' => false,
            ];
            if ($hasEmployee) {
                $employeeId = (string) $_SESSION['employee_id'];
                $existingAttendance = fetchEmployeeAttendanceRecord($employeeId);
                $legacyStartTime = (int) ($_SESSION['attendance_start_time_ms'] ?? 0);
                if (
                    !$existingAttendance
                    && ($_SESSION['attendance_employee_id'] ?? null) === $employeeId
                    && !empty($_SESSION['attendance_checked_in'])
                    && $legacyStartTime > 0
                    && date('Y-m-d', (int) floor($legacyStartTime / 1000)) === date('Y-m-d')
                ) {
                    $legacyStartAt = date('Y-m-d H:i:s', (int) floor($legacyStartTime / 1000));
                    startEmployeeAttendance($employeeId, $legacyStartAt, !empty($_SESSION['attendance_break_active']));
                }
                $attendance = getEmployeeAttendanceState($employeeId);
            }

            echo json_encode([
                'loggedIn' => $loggedIn,
                'hasEmployee' => $hasEmployee,
                'employee' => $employee,
                'isTeamLeader' => $isTeamLeader,
                'leader' => $leader,
                'attendance' => $attendance,
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'attendance_record') {
            if (empty($_SESSION['employee_id'])) {
                http_response_code(401);
                echo json_encode(['success' => false, 'error' => 'Please sign in as an employee to view attendance.']);
                exit;
            }

            $attendanceDate = validateAttendanceDate((string) ($_GET['date'] ?? date('Y-m-d')));
            if ($attendanceDate > date('Y-m-d')) {
                throw new InvalidArgumentException('Attendance cannot be viewed for a future date.');
            }
            echo json_encode([
                'success' => true,
                'attendance' => getEmployeeAttendanceState((string) $_SESSION['employee_id'], $attendanceDate),
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'attendance_month') {
            if (empty($_SESSION['employee_id'])) {
                http_response_code(401);
                echo json_encode(['success' => false, 'error' => 'Please sign in as an employee to view attendance.']);
                exit;
            }

            $month = (string) ($_GET['month'] ?? date('Y-m'));
            $monthDate = DateTime::createFromFormat('!Y-m-d', $month . '-01');
            if (!preg_match('/^\d{4}-\d{2}$/', $month) || !$monthDate || $monthDate->format('Y-m') !== $month) {
                throw new InvalidArgumentException('Choose a valid attendance month.');
            }

            $monthStart = $monthDate->format('Y-m-d');
            $currentDate = date('Y-m-d');
            if ($monthStart > $currentDate) {
                throw new InvalidArgumentException('Future attendance months are not available.');
            }
            $monthLastDay = date('Y-m-t', strtotime($monthStart));
            $monthEnd = min($monthLastDay, $currentDate);
            $statuses = [];
            $recordsByDate = [];

            foreach (fetchEmployeeAttendanceMonth((string) $_SESSION['employee_id'], $monthStart, $monthEnd) as $record) {
                $recordsByDate[(string) $record['attendance_date']] = $record;
            }

            $records = [];
            $date = new DateTime($monthStart);
            $lastDate = new DateTime($monthEnd);
            while ($date <= $lastDate) {
                $attendanceDate = $date->format('Y-m-d');
                $record = $recordsByDate[$attendanceDate] ?? [];
                $firstCheckInAt = $record['first_check_in_at'] ?? null;
                $status = !empty($firstCheckInAt) ? 'present' : 'absent';
                $totalSeconds = (int) ($record['accumulated_seconds'] ?? 0);

                if (!empty($record['active_since'])) {
                    $activeSince = strtotime((string) $record['active_since']);
                    $dayEnd = strtotime($attendanceDate . ' +1 day');
                    $dayStart = strtotime($attendanceDate);
                    if ($activeSince !== false && $dayEnd !== false && $dayStart !== false) {
                        $totalSeconds += max(0, min(time(), $dayEnd) - max($activeSince, $dayStart));
                    }
                }

                $statuses[$attendanceDate] = $status;
                $records[] = [
                    'attendanceDate' => $attendanceDate,
                    'status' => $status,
                    'firstCheckInAt' => $firstCheckInAt,
                    'totalSeconds' => $totalSeconds,
                    'absenceReason' => $record['absence_reason'] ?? '',
                ];
                $date->modify('+1 day');
            }

            echo json_encode([
                'success' => true,
                'month' => $month,
                'currentDate' => $currentDate,
                'statuses' => $statuses,
                'records' => $records,
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'get_employee_leave_requests') {
            if (empty($_SESSION['employee_id'])) {
                http_response_code(401);
                echo json_encode(['success' => false, 'error' => 'Please sign in as an employee to view leave requests.']);
                exit;
            }

            echo json_encode([
                'success' => true,
                'requests' => fetchEmployeeLeaveRequests((string) $_SESSION['employee_id']),
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'leadership_contacts') {
            echo json_encode(['success' => true, 'leaders' => fetchTeamLeaders()], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'get_leader_portal_data') {
            if (empty($_SESSION['is_team_leader'])) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Team Leader authentication required.'], JSON_PRETTY_PRINT);
                exit;
            }

            $tasks = fetchDetailedTasks(null, true);
            $reports = fetchWorkReports(null, true, $_SESSION['leader_id'] ?? null);
            $leaveRequests = fetchLeaveRequestsForLeader();
            $employees = fetchEmployees();

            echo json_encode([
                'success' => true,
                'tasks' => $tasks,
                'reports' => $reports,
                'leave_requests' => $leaveRequests,
                'employees' => $employees,
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'get_task_reports') {
            $isLeader = !empty($_SESSION['is_team_leader']);
            $employeeId = $isLeader ? ($_GET['employee_id'] ?? null) : ($_SESSION['employee_id'] ?? null);

            $tasks = fetchDetailedTasks($employeeId, $isLeader);
            $reports = fetchWorkReports($employeeId, $isLeader, $isLeader ? ($_SESSION['leader_id'] ?? null) : null);

            // Compute overall tracking statistics
            $totalTasks = count($tasks);
            $completedTasks = 0;
            $totalProgress = 0;
            foreach ($tasks as $t) {
                $p = (int) ($t['progress_percent'] ?? 0);
                $totalProgress += $p;
                if ($p >= 100 || strtolower($t['status'] ?? '') === 'completed') {
                    $completedTasks++;
                }
            }
            $avgTaskProgress = $totalTasks > 0 ? round($totalProgress / $totalTasks) : 0;

            $totalReports = count($reports);
            $totalHours = 0.0;
            $totalReportCompletion = 0;
            foreach ($reports as $r) {
                $totalHours += (float) ($r['hours_spent'] ?? 0);
                $totalReportCompletion += (int) ($r['completion_rate'] ?? 0);
            }
            $avgReportCompletion = $totalReports > 0 ? round($totalReportCompletion / $totalReports) : 0;

            echo json_encode([
                'success' => true,
                'tasks' => $tasks,
                'reports' => $reports,
                'stats' => [
                    'total_tasks' => $totalTasks,
                    'completed_tasks' => $completedTasks,
                    'avg_task_progress' => $avgTaskProgress,
                    'total_reports' => $totalReports,
                    'total_hours' => round($totalHours, 2),
                    'avg_report_completion' => $avgReportCompletion,
                ]
            ], JSON_PRETTY_PRINT);
            exit;
        }

        echo json_encode(['employees' => fetchEmployees()], JSON_PRETTY_PRINT);
        exit;
    }

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'submit_leave_request') {
        if (empty($_SESSION['employee_id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in as an employee to apply for leave.']);
            exit;
        }

        $leaveRequest = insertEmployeeLeaveRequest(
            (string) $_SESSION['employee_id'],
            (string) ($_POST['start_date'] ?? ''),
            (string) ($_POST['end_date'] ?? ''),
            (string) ($_POST['leave_type'] ?? ''),
            (string) ($_POST['reason'] ?? '')
        );
        echo json_encode(['success' => true, 'request' => $leaveRequest], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'review_leave_request') {
        if (empty($_SESSION['is_team_leader'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Team Leader authentication required.']);
            exit;
        }

        $requestId = (int) ($_POST['request_id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        $status = $decision === 'approve' ? 'Approved' : ($decision === 'reject' ? 'Rejected' : '');
        if (!reviewEmployeeLeaveRequest($requestId, $status, (string) ($_SESSION['leader_id'] ?? ''))) {
            throw new RuntimeException('This leave request has already been reviewed or no longer exists.');
        }
        echo json_encode([
            'success' => true,
            'leave_requests' => fetchLeaveRequestsForLeader(),
        ], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'attendance_update') {
        if (empty($_SESSION['employee_id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in as an employee to update attendance.']);
            exit;
        }

        $attendanceAction = (string) ($_POST['attendance_action'] ?? '');
        $employeeId = (string) $_SESSION['employee_id'];
        if ($attendanceAction === 'check_in') {
            startEmployeeAttendance($employeeId);
        } elseif ($attendanceAction === 'check_out') {
            endEmployeeAttendance($employeeId);
        } elseif ($attendanceAction === 'break' || $attendanceAction === 'resume') {
            setEmployeeAttendanceBreak($employeeId, $attendanceAction === 'break');
        } elseif ($attendanceAction === 'mark_absent') {
            $absenceDate = (string) ($_POST['attendance_date'] ?? date('Y-m-d'));
            $absenceReason = (string) ($_POST['absence_reason'] ?? '');
            $recordedAbsence = recordEmployeeAbsence($employeeId, $absenceDate, $absenceReason);
        } else {
            throw new InvalidArgumentException('Invalid attendance action.');
        }

        echo json_encode([
            'success' => true,
            'attendance' => getEmployeeAttendanceState($employeeId),
            'recordedAbsence' => $recordedAbsence ?? null,
        ], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'submit_help_request') {
        $request = [
            'name' => trim((string) ($_POST['name'] ?? $_SESSION['employee_name'] ?? $_SESSION['leader_name'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? $_SESSION['employee_email'] ?? $_SESSION['leader_email'] ?? '')),
            'audience' => trim((string) ($_POST['audience'] ?? 'Team')),
            'urgency' => trim((string) ($_POST['urgency'] ?? 'Normal')),
            'subject' => trim((string) ($_POST['subject'] ?? '')),
            'details' => trim((string) ($_POST['details'] ?? '')),
        ];
        if ($request['name'] === '' || !filter_var($request['email'], FILTER_VALIDATE_EMAIL) || $request['subject'] === '' || $request['details'] === '') {
            throw new InvalidArgumentException('Please provide your name, valid email, subject, and details.');
        }
        echo json_encode(['success' => insertSupportRequest($request)], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'post_detailed_task') {
        $employeeId = trim((string) ($_POST['employee_id'] ?? ($_SESSION['employee_id'] ?? '')));
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $priority = trim((string) ($_POST['priority'] ?? 'Medium'));
        $category = trim((string) ($_POST['category'] ?? 'General'));
        $estimatedHours = (float) ($_POST['estimated_hours'] ?? 0.0);
        $progressPercent = (int) ($_POST['progress_percent'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? 'In Progress'));
        $visibleToLeaderOnly = isset($_POST['visible_to_leader_only']) ? (int) $_POST['visible_to_leader_only'] : 1;

        $task = insertDetailedTask([
            'employee_id' => $employeeId,
            'title' => $title,
            'description' => $description,
            'priority' => $priority,
            'category' => $category,
            'estimated_hours' => $estimatedHours,
            'progress_percent' => $progressPercent,
            'status' => $status,
            'visible_to_leader_only' => $visibleToLeaderOnly,
        ]);

        echo json_encode(['success' => true, 'task' => $task], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'submit_work_report') {
        $employeeId = trim((string) ($_POST['employee_id'] ?? ($_SESSION['employee_id'] ?? '')));
        $reportTitle = trim((string) ($_POST['report_title'] ?? ''));
        $workSummary = trim((string) ($_POST['work_summary'] ?? ''));
        $deliverables = trim((string) ($_POST['deliverables'] ?? ''));
        $blockers = trim((string) ($_POST['blockers'] ?? ''));
        $hoursSpent = (float) ($_POST['hours_spent'] ?? 0.0);
        $completionRate = (int) ($_POST['completion_rate'] ?? 0);
        $teamLeaderId = trim((string) ($_POST['team_leader_id'] ?? ''));
        if (empty($_SESSION['employee_id']) || $employeeId !== $_SESSION['employee_id']) {
            throw new RuntimeException('Please sign in as the employee submitting this report.');
        }
        $leaders = fetchTeamLeaders();
        $validLeaderIds = array_column($leaders, 'leader_id');
        if (!in_array($teamLeaderId, $validLeaderIds, true)) {
            throw new InvalidArgumentException('Please select a valid team leader recipient.');
        }

        $report = insertWorkReport([
            'employee_id' => $employeeId,
            'report_title' => $reportTitle,
            'work_summary' => $workSummary,
            'deliverables' => $deliverables,
            'blockers' => $blockers,
            'hours_spent' => $hoursSpent,
            'completion_rate' => $completionRate,
            'team_leader_id' => $teamLeaderId,
        ]);

        echo json_encode(['success' => true, 'report' => $report], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'update_task_progress') {
        $taskId = (int) ($_POST['task_id'] ?? 0);
        $progressPercent = (int) ($_POST['progress_percent'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? 'In Progress'));

        if ($taskId <= 0) {
            throw new InvalidArgumentException('Invalid task ID.');
        }

        $result = updateTaskProgress($taskId, $progressPercent, $status);
        echo json_encode(['success' => (bool) $result], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'update_leader_feedback') {
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $feedback = trim((string) ($_POST['leader_feedback'] ?? ''));
        $status = trim((string) ($_POST['status'] ?? 'Reviewed'));

        if ($reportId <= 0 || $feedback === '') {
            throw new InvalidArgumentException('Report ID and leader feedback are required.');
        }

        $result = updateReportLeaderFeedback($reportId, $feedback, $status);
        echo json_encode(['success' => (bool) $result], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'leader_login') {
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        $leader = authenticateTeamLeader($username, $password);
        if (!$leader) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid Team Leader credentials. (Demo: leader / leader123)']);
            exit;
        }

        $_SESSION['is_team_leader'] = true;
        $_SESSION['leader_id'] = $leader['leader_id'] ?? 'TL-2026-0001';
        $_SESSION['leader_username'] = $leader['username'];
        $_SESSION['leader_name'] = $leader['name'];
        $_SESSION['leader_department'] = $leader['department'] ?? 'Executive Management';
        $_SESSION['leader_email'] = $leader['email'] ?? '';

        $emailSent = sendAuthNotificationEmail($_SESSION['leader_email'], $leader['name'], 'login');

        echo json_encode(['success' => true, 'leader' => $leader, 'email_sent' => $emailSent], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'create_team_leader') {
        $secKey = strtoupper(trim((string) ($_POST['sec_key'] ?? $_POST['secKey'] ?? '')));
        $firstName = trim((string) ($_POST['first_name'] ?? $_POST['firstName'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? $_POST['lastName'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $department = trim((string) ($_POST['department'] ?? 'Executive Management'));
        $teamSize = trim((string) ($_POST['team_size'] ?? $_POST['teamSize'] ?? '1-5 Members'));
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $photoPath = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $photoPath = saveUploadedPhoto($_FILES['photo']);
        }

        // Security key verification (accepts NORTHSTAR-LEADER-2026 or empty)
        if ($secKey !== '' && $secKey !== 'NORTHSTAR-LEADER-2026' && $secKey !== 'NORTHSTAR') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid Organization Security Key (use: NORTHSTAR-LEADER-2026).'], JSON_PRETTY_PRINT);
            exit;
        }

        if (strlen($password) < 4) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Password must be at least 4 characters long.'], JSON_PRETTY_PRINT);
            exit;
        }

        $leader = insertTeamLeader([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'department' => $department,
            'username' => $username,
            'password' => $password,
            'photo_path' => $photoPath,
        ]);

        $_SESSION['is_team_leader'] = true;
        $_SESSION['leader_id'] = $leader['leader_id'];
        $_SESSION['leader_username'] = $leader['username'];
        $_SESSION['leader_name'] = $leader['name'];
        $_SESSION['leader_department'] = $leader['department'];
        $_SESSION['leader_email'] = $leader['email'] ?? '';

        echo json_encode(['success' => true, 'leader' => $leader], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'leader_logout') {
        $emailSent = sendAuthNotificationEmail($_SESSION['leader_email'] ?? '', $_SESSION['leader_name'] ?? 'Team Leader', 'logout');
        unset($_SESSION['is_team_leader'], $_SESSION['leader_id'], $_SESSION['leader_username'], $_SESSION['leader_name'], $_SESSION['leader_department']);
        unset($_SESSION['leader_email']);
        echo json_encode(['success' => true, 'email_sent' => $emailSent], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'login') {
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');

        $employee = authenticateEmployee($username, $password);
        if (!$employee) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Invalid username or password. (Demo: employee123 / employee123)']);
            exit;
        }

        $_SESSION['employee_id'] = $employee['employee_id'];
        $_SESSION['employee_name'] = $employee['name'];
        $_SESSION['employee_department'] = $employee['department'];
        $_SESSION['employee_email'] = $employee['email'];

        $emailSent = sendAuthNotificationEmail($employee['email'], $employee['name'], 'login');

        echo json_encode(['success' => true, 'employee' => $employee, 'email_sent' => $emailSent], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'logout' || $action === 'logout_all') {
        $recipientEmail = $_SESSION['employee_email'] ?? $_SESSION['leader_email'] ?? '';
        $recipientName = $_SESSION['employee_name'] ?? $_SESSION['leader_name'] ?? 'Northstar Pulse member';
        $emailSent = sendAuthNotificationEmail($recipientEmail, $recipientName, 'logout');
        session_unset();
        session_destroy();
        echo json_encode(['success' => true, 'email_sent' => $emailSent], JSON_PRETTY_PRINT);
        exit;
    }

    // Handle Employee Registration (action === 'register', 'signup', 'create_employee', or default POST)
    $photoPath = null;

    if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $photoPath = saveUploadedPhoto($_FILES['photo']);
    }

    $employee = insertEmployee([
        'first_name' => $_POST['firstName'] ?? $_POST['first_name'] ?? '',
        'last_name' => $_POST['lastName'] ?? $_POST['last_name'] ?? '',
        'email' => $_POST['email'] ?? '',
        'department' => $_POST['department'] ?? 'Product Design',
        'start_date' => $_POST['startDate'] ?? $_POST['start_date'] ?? date('Y-m-d'),
        'username' => $_POST['username'] ?? '',
        'password' => $_POST['password'] ?? '',
        'photo_path' => $photoPath,
    ]);

    $password = (string) ($_POST['password'] ?? '');
    $emailSent = sendEmployeeCredentialsEmail(
        $employee['email'],
        $employee['name'],
        $employee['username'],
        $password,
        $employee['department']
    );

    $_SESSION['employee_id'] = $employee['employee_id'];
    $_SESSION['employee_name'] = $employee['name'];
    $_SESSION['employee_department'] = $employee['department'];
    $_SESSION['employee_email'] = $employee['email'];

    echo json_encode(['success' => true, 'employee' => $employee, 'email_sent' => $emailSent], JSON_PRETTY_PRINT);
} catch (Throwable $exception) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $exception->getMessage()]);
}
