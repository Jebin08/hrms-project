<?php
// controllers/employee_controller.php

require_once '../config/db.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── GET DISTRICTS (for dynamic dropdown) ─────────
if ($action == 'get_districts') {
    $state_id = (int)($_GET['state_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT id, name FROM districts WHERE state_id = ? ORDER BY name");
    $stmt->execute([$state_id]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── GET SINGLE EMPLOYEE (for edit form) ──────────
if ($action == 'get_employee') {
    auth_check();
    $id   = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM vw_employees WHERE id = ?");
    $stmt->execute([$id]);
    $emp  = $stmt->fetch();
    echo json_encode($emp ? $emp : ['status' => 'error']);
    exit;
}

// ── GET ALL EMPLOYEES (dashboard table) ──────────
if ($action == 'get_all') {
    auth_check();
    $rows = $pdo->query("SELECT * FROM vw_employees")->fetchAll();
    echo json_encode($rows);
    exit;
}

// ── ADD EMPLOYEE ─────────────────────────────────
if ($action == 'add') {
    auth_check();
    csrf_check();

    // Collect inputs
    $name     = clean($_POST['name'] ?? '');
    $email    = clean($_POST['email'] ?? '');
    $phone    = clean($_POST['phone'] ?? '');
    $age      = (int)($_POST['age'] ?? 0);
    $state_id = (int)($_POST['state_id'] ?? 0);
    $dist_id  = (int)($_POST['district_id'] ?? 0);
    $gender   = clean($_POST['gender'] ?? '');
    $skills   = isset($_POST['skills']) ? implode(', ', $_POST['skills']) : '';
    $username = clean($_POST['username'] ?? '');
    $pass     = $_POST['password'] ?? '';
    $cpass    = $_POST['confirm_password'] ?? '';

    // Server validation
    $err = validate_employee($name, $email, $phone, $age, $state_id, $dist_id, $gender, $skills, $username, $pass, $cpass, false, 0);
    if ($err) { echo json_encode($err); exit; }

    // Check duplicate email
    $stmt = $pdo->prepare("SELECT id FROM employees WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) { echo json_encode(['status'=>'error','field'=>'email','msg'=>'Email already used.']); exit; }

    // Check duplicate username
    $stmt = $pdo->prepare("SELECT id FROM employees WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) { echo json_encode(['status'=>'error','field'=>'username','msg'=>'Username already taken.']); exit; }

    // File upload
    $file_path = handle_upload();
    if (isset($file_path['status'])) { echo json_encode($file_path); exit; }

    // Insert using PostgreSQL function
    $hashed = password_hash($pass, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("SELECT fn_add_employee(?,?,?,?,?,?,?,?,?,?,?) AS new_id");
    $stmt->execute([$name, $email, $phone, $age, $state_id, $dist_id, $gender, $skills, $file_path, $username, $hashed]);
    $row = $stmt->fetch();

    echo json_encode(['status' => 'success', 'msg' => 'Employee added successfully!', 'id' => $row['new_id']]);
    exit;
}

// ── EDIT EMPLOYEE ─────────────────────────────────
if ($action == 'edit') {
    auth_check();
    csrf_check();

    $id       = (int)($_POST['emp_id'] ?? 0);
    $name     = clean($_POST['name'] ?? '');
    $email    = clean($_POST['email'] ?? '');
    $phone    = clean($_POST['phone'] ?? '');
    $age      = (int)($_POST['age'] ?? 0);
    $state_id = (int)($_POST['state_id'] ?? 0);
    $dist_id  = (int)($_POST['district_id'] ?? 0);
    $gender   = clean($_POST['gender'] ?? '');
    $skills   = isset($_POST['skills']) ? implode(', ', $_POST['skills']) : '';
    $username = clean($_POST['username'] ?? '');
    $pass     = $_POST['password'] ?? '';
    $cpass    = $_POST['confirm_password'] ?? '';

    // Server validation (edit = true, so password optional)
    $err = validate_employee($name, $email, $phone, $age, $state_id, $dist_id, $gender, $skills, $username, $pass, $cpass, true, $id);
    if ($err) { echo json_encode($err); exit; }

    // Check duplicate email (exclude self)
    $stmt = $pdo->prepare("SELECT id FROM employees WHERE email = ? AND id != ?");
    $stmt->execute([$email, $id]);
    if ($stmt->fetch()) { echo json_encode(['status'=>'error','field'=>'email','msg'=>'Email already used.']); exit; }

    $stmt = $pdo->prepare("SELECT id FROM employees WHERE username = ? AND id != ?");
    $stmt->execute([$username, $id]);
    if ($stmt->fetch()) { echo json_encode(['status'=>'error','field'=>'username','msg'=>'Username already taken.']); exit; }

    // File upload (optional on edit)
    $file_path = '';
    if (!empty($_FILES['emp_file']['name'])) {
        $file_path = handle_upload();
        if (isset($file_path['status'])) { echo json_encode($file_path); exit; }
    }

    $hashed = !empty($pass) ? password_hash($pass, PASSWORD_BCRYPT) : '';

    // Update using PostgreSQL function
    $stmt = $pdo->prepare("SELECT fn_edit_employee(?,?,?,?,?,?,?,?,?,?,?,?) AS result");
    $stmt->execute([$id, $name, $email, $phone, $age, $state_id, $dist_id, $gender, $skills, $file_path, $username, $hashed]);

    echo json_encode(['status' => 'success', 'msg' => 'Employee updated successfully!']);
    exit;
}

// ── DELETE EMPLOYEE ───────────────────────────────
if ($action == 'delete') {
    auth_check();
    csrf_check();

    $id = (int)($_POST['emp_id'] ?? 0);
    if ($id <= 0) { echo json_encode(['status'=>'error','msg'=>'Invalid ID.']); exit; }

    $stmt = $pdo->prepare("SELECT fn_delete_employee(?) AS result");
    $stmt->execute([$id]);

    echo json_encode(['status' => 'success', 'msg' => 'Employee deleted.']);
    exit;
}

// ─────────────────────────────────────────────────
// HELPER: Server-side validation
// ─────────────────────────────────────────────────
function validate_employee($name, $email, $phone, $age, $state_id, $dist_id, $gender, $skills, $username, $pass, $cpass, $is_edit, $id) {
    if (empty($name))
        return ['status'=>'error','field'=>'name','msg'=>'Name is required.'];
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL))
        return ['status'=>'error','field'=>'email','msg'=>'Valid email required.'];
    if (!preg_match('/^[0-9]{10}$/', $phone))
        return ['status'=>'error','field'=>'phone','msg'=>'Phone must be 10 digits.'];
    if ($age < 18 || $age > 65)
        return ['status'=>'error','field'=>'age','msg'=>'Age must be 18 to 65.'];
    if ($state_id <= 0)
        return ['status'=>'error','field'=>'state_id','msg'=>'Select a state.'];
    if ($dist_id <= 0)
        return ['status'=>'error','field'=>'district_id','msg'=>'Select a district.'];
    if (!in_array($gender, ['male','female','other']))
        return ['status'=>'error','field'=>'gender','msg'=>'Select a gender.'];
    if (empty($skills))
        return ['status'=>'error','field'=>'skills','msg'=>'Select at least one skill.'];
    if (empty($username))
        return ['status'=>'error','field'=>'username','msg'=>'Username is required.'];
    if (!$is_edit) {
        if (strlen($pass) < 6)
            return ['status'=>'error','field'=>'password','msg'=>'Password min 6 characters.'];
        if ($pass !== $cpass)
            return ['status'=>'error','field'=>'confirm_password','msg'=>'Passwords do not match.'];
    } else {
        if (!empty($pass) && strlen($pass) < 6)
            return ['status'=>'error','field'=>'password','msg'=>'Password min 6 characters.'];
        if (!empty($pass) && $pass !== $cpass)
            return ['status'=>'error','field'=>'confirm_password','msg'=>'Passwords do not match.'];
    }
    return null;
}

// ─────────────────────────────────────────────────
// HELPER: File upload
// ─────────────────────────────────────────────────
function handle_upload() {
    if (empty($_FILES['emp_file']['name'])) return '';

    $file     = $_FILES['emp_file'];
    $allowed  = ['image/jpeg','image/png','image/gif','application/pdf'];
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $mime     = $finfo->file($file['tmp_name']);

    if ($file['error'] != 0)
        return ['status'=>'error','msg'=>'File upload failed.'];
    if ($file['size'] > 2 * 1024 * 1024)
        return ['status'=>'error','msg'=>'File too large. Max 2MB.'];
    if (!in_array($mime, $allowed))
        return ['status'=>'error','msg'=>'Only JPG, PNG, PDF allowed.'];

    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest     = '../uploads/' . $filename;

    if (!is_dir('../uploads/')) mkdir('../uploads/', 0755, true);
    move_uploaded_file($file['tmp_name'], $dest);

    return $filename;
}

echo json_encode(['status' => 'error', 'msg' => 'Unknown action.']);
