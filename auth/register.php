<?php
/**
 * UniSwap - Student Registration
 * Multi-field registration with client/server validation, password strength meter, and OTP dispatch
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

// Redirect logged in users
require_guest();

$errors = [];
$formData = [
    'full_name'        => '',
    'email'            => '',
    'phone'            => '',
    'university_id_no' => '',
    'course'           => 'BCA',
    'year'             => '3rd Year',
    'hostel_or_area'   => '',
    'city'             => 'Jaipur'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['full_name']        = trim($_POST['full_name'] ?? '');
    $formData['email']            = strtolower(trim($_POST['email'] ?? ''));
    $formData['phone']            = trim($_POST['phone'] ?? '');
    $formData['university_id_no'] = strtoupper(trim($_POST['university_id_no'] ?? ''));
    $formData['course']           = trim($_POST['course'] ?? '');
    $formData['year']             = trim($_POST['year'] ?? '');
    $formData['hostel_or_area']   = trim($_POST['hostel_or_area'] ?? '');
    $formData['city']             = trim($_POST['city'] ?? 'Jaipur');
    $password                     = $_POST['password'] ?? '';
    $confirmPassword              = $_POST['confirm_password'] ?? '';
    $agreeTerms                   = !empty($_POST['agree_terms']);

    // Validation
    if (empty($formData['full_name']) || strlen($formData['full_name']) < 3) {
        $errors['full_name'] = 'Please enter your full official name (at least 3 characters).';
    }

    if (empty($formData['email']) || !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (empty($formData['phone']) || !preg_match('/^[6-9]\d{9}$/', $formData['phone'])) {
        $errors['phone'] = 'Please enter a valid 10-digit Indian mobile number.';
    }

    if (empty($formData['university_id_no'])) {
        $errors['university_id_no'] = 'University Registration / Student ID number is required.';
    }

    if (empty($formData['hostel_or_area'])) {
        $errors['hostel_or_area'] = 'Please specify your hostel block or local Jaipur residence area.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (!$agreeTerms) {
        $errors['agree_terms'] = 'You must agree to the UniSwap Campus Marketplace guidelines.';
    }

    // Check if email already registered
    if (empty($errors['email'])) {
        $db = get_db();
        $checkStmt = $db->prepare("SELECT id, email_verified FROM users WHERE email = ? LIMIT 1");
        $checkStmt->execute([$formData['email']]);
        $existing = $checkStmt->fetch();

        if ($existing) {
            if ($existing['email_verified']) {
                $errors['email'] = 'An account with this email already exists. Please log in.';
            } else {
                // User started registration earlier but did not verify OTP
                $userId = (int)$existing['id'];
                // Update user details with new password
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $upd = $db->prepare("
                    UPDATE users
                    SET full_name = ?, phone = ?, password_hash = ?, university_id_no = ?, course = ?, year = ?, hostel_or_area = ?, city = ?
                    WHERE id = ?
                ");
                $upd->execute([
                    $formData['full_name'], $formData['phone'], $hash,
                    $formData['university_id_no'], $formData['course'], $formData['year'],
                    $formData['hostel_or_area'], $formData['city'], $userId
                ]);

                // Generate new OTP (using strictly PHP IST timestamps)
                $otp = issue_email_otp($db, $userId, 'signup', OTP_EXPIRY_MINUTES * 60);

                send_otp_email($formData['email'], $formData['full_name'], $otp, 'signup');

                $_SESSION['pending_user_id'] = $userId;
                $_SESSION['pending_email'] = $formData['email'];
                $_SESSION['pending_name'] = $formData['full_name'];
                $_SESSION['otp_purpose'] = 'signup';

                header("Location: " . BASE_URL . "/auth/verify_otp.php");
                exit;
            }
        }
    }

    // Insert new user if no errors
    if (empty($errors)) {
        try {
            $db = get_db();
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $now = date('Y-m-d H:i:s');
            $stmt = $db->prepare("
                INSERT INTO users (full_name, email, phone, password_hash, role, university_id_no, course, year, hostel_or_area, city, email_verified, verification_status, created_at)
                VALUES (?, ?, ?, ?, 'student', ?, ?, ?, ?, ?, 0, 'unverified', ?)
            ");
            $stmt->execute([
                $formData['full_name'],
                $formData['email'],
                $formData['phone'],
                $hash,
                $formData['university_id_no'],
                $formData['course'],
                $formData['year'],
                $formData['hostel_or_area'],
                $formData['city'],
                $now
            ]);

            $userId = (int)$db->lastInsertId();

            // Generate 6-digit OTP (strictly PHP IST timestamps)
            $otp = issue_email_otp($db, $userId, 'signup', OTP_EXPIRY_MINUTES * 60);

            // Dispatch OTP email (or DEV_MODE log)
            send_otp_email($formData['email'], $formData['full_name'], $otp, 'signup');

            $_SESSION['pending_user_id'] = $userId;
            $_SESSION['pending_email'] = $formData['email'];
            $_SESSION['pending_name'] = $formData['full_name'];
            $_SESSION['otp_purpose'] = 'signup';

            log_activity($userId, 'User Registered (Pending OTP)', $db);

            header("Location: " . BASE_URL . "/auth/verify_otp.php");
            exit;

        } catch (Exception $e) {
            $errors['general'] = 'Registration failed due to a server error. Please try again.';
        }
    }
}

$pageTitle = 'Student Registration';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:52px; height:52px; font-size:1.6rem;">
                        <i class="bi bi-mortarboard-fill"></i>
                    </div>
                    <h2 class="fw-bold text-dark">Join UniSwap Marketplace</h2>
                    <p class="text-secondary small">Exclusive to students and faculty of JECRC University, Jaipur</p>
                </div>

                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div><?= e($errors['general']) ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('auth/register.php') ?>" novalidate id="registerForm">
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <!-- Full Name -->
                        <div class="col-md-12">
                            <label class="form-label fw-semibold small">Full Official Name *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-person"></i></span>
                                <input type="text" name="full_name" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>" value="<?= e($formData['full_name']) ?>" placeholder="e.g. Aarav Sharma" required>
                                <?php if (isset($errors['full_name'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['full_name']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Email -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Email Address *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope"></i></span>
                                <input type="email" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" value="<?= e($formData['email']) ?>" placeholder="student@jecrcu.edu.in" required>
                                <?php if (isset($errors['email'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="form-text" style="font-size:0.75rem;">OTP verification code will be sent here.</div>
                        </div>

                        <!-- Mobile Phone -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Mobile Number *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted">+91</span>
                                <input type="tel" name="phone" maxlength="10" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" value="<?= e($formData['phone']) ?>" placeholder="9829123456" required>
                                <?php if (isset($errors['phone'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['phone']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- University ID No -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">University Roll / ID Number *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-person-badge"></i></span>
                                <input type="text" name="university_id_no" class="form-control <?= isset($errors['university_id_no']) ? 'is-invalid' : '' ?>" value="<?= e($formData['university_id_no']) ?>" placeholder="e.g. JU-2023-BCA-042" required>
                                <?php if (isset($errors['university_id_no'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['university_id_no']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Course -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Course / Department *</label>
                            <select name="course" class="form-select" required>
                                <option value="BCA" <?= $formData['course'] === 'BCA' ? 'selected' : '' ?>>BCA (Computer Applications)</option>
                                <option value="B.Tech CSE" <?= $formData['course'] === 'B.Tech CSE' ? 'selected' : '' ?>>B.Tech Computer Science</option>
                                <option value="B.Tech AI/ML" <?= $formData['course'] === 'B.Tech AI/ML' ? 'selected' : '' ?>>B.Tech AI & Data Science</option>
                                <option value="MCA" <?= $formData['course'] === 'MCA' ? 'selected' : '' ?>>MCA</option>
                                <option value="BBA" <?= $formData['course'] === 'BBA' ? 'selected' : '' ?>>BBA</option>
                                <option value="MBA" <?= $formData['course'] === 'MBA' ? 'selected' : '' ?>>MBA</option>
                                <option value="B.Com" <?= $formData['course'] === 'B.Com' ? 'selected' : '' ?>>B.Com</option>
                                <option value="B.Sc" <?= $formData['course'] === 'B.Sc' ? 'selected' : '' ?>>B.Sc</option>
                                <option value="Other" <?= $formData['course'] === 'Other' ? 'selected' : '' ?>>Other Program</option>
                            </select>
                        </div>

                        <!-- Year -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Academic Year / Semester *</label>
                            <select name="year" class="form-select" required>
                                <option value="1st Year" <?= $formData['year'] === '1st Year' ? 'selected' : '' ?>>1st Year (Freshman)</option>
                                <option value="2nd Year" <?= $formData['year'] === '2nd Year' ? 'selected' : '' ?>>2nd Year (Sophomore)</option>
                                <option value="3rd Year" <?= $formData['year'] === '3rd Year' ? 'selected' : '' ?>>3rd Year (Junior)</option>
                                <option value="Final Year" <?= $formData['year'] === 'Final Year' ? 'selected' : '' ?>>Final Year (Graduating)</option>
                                <option value="Alumni / Staff" <?= $formData['year'] === 'Alumni / Staff' ? 'selected' : '' ?>>Alumni / Faculty / Staff</option>
                            </select>
                        </div>

                        <!-- Hostel / Campus Location -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Hostel Block / Jaipur Area *</label>
                            <input type="text" name="hostel_or_area" class="form-control <?= isset($errors['hostel_or_area']) ? 'is-invalid' : '' ?>" value="<?= e($formData['hostel_or_area']) ?>" placeholder="e.g. Boys Hostel Block B or Sitapura PG" required>
                            <?php if (isset($errors['hostel_or_area'])): ?>
                                <div class="invalid-feedback"><?= e($errors['hostel_or_area']) ?></div>
                            <?php endif; ?>
                        </div>

                        <!-- Password -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Create Password *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-lock"></i></span>
                                <input type="password" name="password" id="passwordInput" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" placeholder="Min 8 characters" required>
                                <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn"><i class="bi bi-eye"></i></button>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                                <?php endif; ?>
                            </div>
                            <!-- Strength Meter -->
                            <div class="progress mt-2" style="height: 5px;">
                                <div id="strengthBar" class="progress-bar bg-danger" role="progressbar" style="width: 0%"></div>
                            </div>
                            <div id="strengthText" class="form-text" style="font-size:0.75rem;">Password strength: Enter password</div>
                        </div>

                        <!-- Confirm Password -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Confirm Password *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-check"></i></span>
                                <input type="password" name="confirm_password" id="confirmPasswordInput" class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>" placeholder="Repeat password" required>
                                <?php if (isset($errors['confirm_password'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['confirm_password']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Terms Checkbox -->
                        <div class="col-12 mt-3">
                            <div class="form-check">
                                <input class="form-check-input <?= isset($errors['agree_terms']) ? 'is-invalid' : '' ?>" type="checkbox" name="agree_terms" id="agreeTerms" value="1" required>
                                <label class="form-check-label small text-secondary" for="agreeTerms">
                                    I agree to the <a href="<?= url('terms.php') ?>" target="_blank">UniSwap Community Rules</a> and understand all campus transactions happen in person at designated university zones.
                                </label>
                                <?php if (isset($errors['agree_terms'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['agree_terms']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="col-12 mt-4">
                            <button type="submit" class="btn btn-primary w-100 py-2 fs-6 shadow-sm">
                                Create Account & Send OTP <i class="bi bi-arrow-right ms-1"></i>
                            </button>
                        </div>
                    </div>
                </form>

                <div class="text-center mt-4 pt-3 border-top">
                    <p class="small text-secondary mb-0">
                        Already have a student account? <a href="<?= url('auth/login.php') ?>" class="fw-bold text-primary">Log In Here</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pwdInput = document.getElementById('passwordInput');
    const toggleBtn = document.getElementById('togglePasswordBtn');
    const strengthBar = document.getElementById('strengthBar');
    const strengthText = document.getElementById('strengthText');

    toggleBtn.addEventListener('click', function () {
        const isPassword = pwdInput.type === 'password';
        pwdInput.type = isPassword ? 'text' : 'password';
        toggleBtn.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });

    pwdInput.addEventListener('input', function () {
        const val = pwdInput.value;
        let score = 0;

        if (val.length >= 8) score += 25;
        if (/[A-Z]/.test(val)) score += 25;
        if (/[0-9]/.test(val)) score += 25;
        if (/[^A-Za-z0-9]/.test(val)) score += 25;

        strengthBar.style.width = score + '%';

        if (score === 0) {
            strengthBar.className = 'progress-bar bg-secondary';
            strengthText.textContent = 'Password strength: Enter password';
        } else if (score <= 25) {
            strengthBar.className = 'progress-bar bg-danger';
            strengthText.textContent = 'Password strength: Weak (use letters, numbers & symbols)';
        } else if (score <= 50) {
            strengthBar.className = 'progress-bar bg-warning';
            strengthText.textContent = 'Password strength: Fair (add uppercase & special character)';
        } else if (score <= 75) {
            strengthBar.className = 'progress-bar bg-info';
            strengthText.textContent = 'Password strength: Good';
        } else {
            strengthBar.className = 'progress-bar bg-success';
            strengthText.textContent = 'Password strength: Strong & Secure!';
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
