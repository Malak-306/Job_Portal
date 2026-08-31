<?php
session_start();

// 1. Session Check (الحماية والتأكد من نوع المستخدم)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);

require_once '../includes/db.php';
include_once '../includes/functions.php';

$success_msg = '';
$error_msg = '';

// 2. جلب بيانات الشركة والمستخدم الحالية
$stmt = mysqli_prepare($conn, "SELECT users.id AS user_id, users.name, users.email, users.phone,
                                       companies.id AS company_id, companies.company_name, companies.description,
                                       companies.website, companies.location, companies.logo
                                FROM companies
                                INNER JOIN users ON companies.user_id = users.id
                                WHERE companies.user_id = ?");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$company = mysqli_fetch_assoc($result) ?? [];

// 3. معالجة تحديث البيانات عند الحفظ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company_name = trim($_POST['company_name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $phone        = trim($_POST['phone'] ?? '');
    $location     = trim($_POST['location'] ?? '');
    $website      = trim($_POST['website'] ?? '');
    $description  = trim($_POST['description'] ?? '');
    $new_pass     = $_POST['new_password'] ?? '';

    if (empty($company_name) || empty($email)) {
        $error_msg = "Company Name and Email are required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = "Please enter a valid email address.";
    } else {
        $logo = $company['logo'] ?? '';

        // رفع/تغيير شعار الشركة
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $img_tmp = $_FILES['logo']['tmp_name'];
            $img_ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];

            if (in_array($img_ext, $allowed)) {
                $upload_img_dir = __DIR__ . '/../uploads/';
                if (!is_dir($upload_img_dir)) {
                    mkdir($upload_img_dir, 0777, true);
                }

                // حذف الشعار القديم إذا وجد لتوفير مساحة السيرفر
                if (!empty($company['logo']) && file_exists($upload_img_dir . $company['logo'])) {
                    unlink($upload_img_dir . $company['logo']);
                }

                // اسم فريد تماماً لمنع التضارب
                $img_name = time() . '_' . bin2hex(random_bytes(4)) . '.' . $img_ext;

                if (move_uploaded_file($img_tmp, $upload_img_dir . $img_name)) {
                    $logo = $img_name;
                }
            } else {
                $error_msg = "Allowed image formats: JPG, JPEG, PNG, WEBP only.";
            }
        }

        // حفظ التعديلات وتحديث كلمة المرور إن وجِدت
        if (empty($error_msg)) {
            mysqli_begin_transaction($conn);
            try {
                if (!empty($new_pass)) {
                    $hashed_pass = password_hash($new_pass, PASSWORD_BCRYPT);
                    $sql_user = "UPDATE users SET email = ?, phone = ?, password = ? WHERE id = ?";
                    $stmt_user = $conn->prepare($sql_user);
                    $stmt_user->bind_param("sssi", $email, $phone, $hashed_pass, $user_id);
                } else {
                    $sql_user = "UPDATE users SET email = ?, phone = ? WHERE id = ?";
                    $stmt_user = $conn->prepare($sql_user);
                    $stmt_user->bind_param("ssi", $email, $phone, $user_id);
                }
                $stmt_user->execute();

                $sql_company = "UPDATE companies SET company_name = ?, description = ?, website = ?, location = ?, logo = ? WHERE user_id = ?";
                $stmt_company = $conn->prepare($sql_company);
                $stmt_company->bind_param("sssssi", $company_name, $description, $website, $location, $logo, $user_id);
                $stmt_company->execute();

                mysqli_commit($conn);

                $success_msg = "Profile updated successfully!";

                // إعادة جلب البيانات فوراً
                mysqli_stmt_execute($stmt);
                $company = mysqli_stmt_get_result($stmt)->fetch_assoc() ?? [];
            } catch (\Throwable $e) {
                mysqli_rollback($conn);
                $error_msg = "An error occurred while saving: " . $e->getMessage();
            }
        }
    }
}

// تجهيز القيم للعرض
$display_name        = $company['company_name'] ?? '';
$display_email       = $company['email'] ?? '';
$display_phone       = $company['phone'] ?? '';
$display_location    = $company['location'] ?? '';
$display_website     = $company['website'] ?? '';
$display_description = $company['description'] ?? '';
$display_logo        = $company['logo'] ?? '';

// مسار الشعار النسبي مع التحقق من وجوده فعلياً
if (!empty($display_logo) && file_exists(__DIR__ . '/../uploads/' . $display_logo)) {
    $display_logo_src = '../uploads/' . $display_logo . '?v=' . time();
} else {
    $display_logo_src = '';
}

include_once "../includes/header.php";
include_once "../includes/nav-company.php";
?>

<!-- FontAwesome & Bootstrap Icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="../assets/css/profilecompany.css">
<link rel="stylesheet" href="../assets/css/style.css">

<!-- =====================================================
     Company Edit Profile — Dark Neon Theme (matches profilecompany.css)
===================================================== -->
<style>
    :root {
        --bg-main: #030712;
        --card-bg: #0f172a;
        --border-color: rgba(255, 255, 255, 0.08);
        --primary-neon: #00d2ff;
        --accent-glow: rgba(0, 210, 255, 0.25);
        --text-main: #f3f4f6;
        --text-muted: #9ca3af;
    }

    body {
        background-color: var(--bg-main) !important;
        color: var(--text-main) !important;
    }

    .profile-card-custom {
        background: var(--card-bg) !important;
        border: 1px solid var(--border-color) !important;
        border-radius: 20px !important;
        box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.5) !important;
        overflow: hidden;
        position: relative;
    }

    .profile-card-custom::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 3px;
        background: linear-gradient(90deg, #0d6efd, var(--primary-neon));
    }

    .profile-header-custom {
        background: linear-gradient(135deg, rgba(13, 110, 253, 0.2), rgba(0, 210, 255, 0.15));
        color: white;
        padding: 35px 20px;
        text-align: center;
        border-bottom: 1px solid var(--border-color);
        border-top-left-radius: 20px;
        border-top-right-radius: 20px;
        margin: -48px -48px 35px -48px;
    }

    .form-control, .form-select {
        background-color: #030712 !important;
        border: 1px solid var(--border-color) !important;
        border-radius: 12px !important;
        padding: 13px 16px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        color: var(--text-main) !important;
        font-size: 0.95rem;
    }

    .form-control::placeholder {
        color: #4b5563 !important;
    }

    .form-control:focus {
        border-color: var(--primary-neon) !important;
        background-color: #030712 !important;
        box-shadow: 0 0 15px var(--accent-glow) !important;
        color: var(--text-main) !important;
    }

    .form-label {
        font-weight: 600;
        color: #e5e7eb !important;
        margin-bottom: 8px;
        font-size: 0.95rem;
    }

    .form-label i {
        color: var(--primary-neon) !important;
        margin-left: 6px;
    }

    .btn-save-custom {
        background: linear-gradient(135deg, #0d6efd, var(--primary-neon));
        border: none;
        color: #030712;
        padding: 13px 45px;
        border-radius: 12px;
        font-size: 1.05rem;
        font-weight: 700;
        transition: all 0.3s ease;
        box-shadow: 0 0 20px rgba(0, 210, 255, 0.3);
    }

    .btn-save-custom:hover {
        background: linear-gradient(135deg, #0b5ed7, #0d6efd);
        box-shadow: 0 0 30px rgba(0, 210, 255, 0.6);
        transform: translateY(-2px);
        color: #ffffff;
    }

    .profile-img-preview {
        width: 140px;
        height: 140px;
        object-fit: cover;
        border-radius: 50%;
        border: 3px solid var(--primary-neon);
        box-shadow: 0 0 25px var(--accent-glow);
        background: #030712;
    }

    .profile-img-placeholder {
        width: 140px;
        height: 140px;
        border-radius: 50%;
        border: 3px solid var(--primary-neon);
        box-shadow: 0 0 25px var(--accent-glow);
        background: rgba(30, 41, 59, 0.8);
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto;
        font-size: 55px;
        font-weight: bold;
        color: var(--primary-neon);
    }

    .alert {
        background-color: rgba(15, 23, 42, 0.9) !important;
        border: 1px solid var(--border-color) !important;
        color: var(--text-main) !important;
        border-radius: 12px !important;
    }

    .alert-success {
        border-color: rgba(34, 197, 94, 0.4) !important;
        color: #4ade80 !important;
    }

    .alert-danger {
        border-color: rgba(239, 68, 68, 0.4) !important;
        color: #f87171 !important;
    }

    .form-text {
        color: var(--text-muted) !important;
    }

    .btn-back-custom {
        border: 1px solid var(--border-color) !important;
        color: var(--text-main) !important;
        border-radius: 30px;
        transition: all 0.3s ease;
    }

    .btn-back-custom:hover {
        background: rgba(0, 210, 255, 0.1) !important;
        border-color: var(--primary-neon) !important;
        color: var(--primary-neon) !important;
    }

    @media (max-width: 768px) {
        .profile-header-custom {
            margin: -32px -32px 25px -32px;
        }
    }
</style>
<!-- ===================================================== -->

<div class="container py-5" dir="ltr">
    <div class="row justify-content-center">
        <div class="col-lg-9">

            <div class="card profile-card-custom p-4 p-md-5">

                <!-- Header -->
                <div class="profile-header-custom">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-2">
                        <div class="text-start">
                            <h2 class="fw-bold mb-1" style="color: #f3f4f6;">
                                <i class="fa-solid fa-user-pen me-2" style="color: var(--primary-neon);"></i> Edit Company Profile
                            </h2>
                            <p class="text-muted mb-0">Update your company information and credentials</p>
                        </div>
                        <a href="profile.php" class="btn btn-outline-light btn-sm btn-back-custom px-3">
                            <i class="fa-solid fa-arrow-left"></i> Back
                        </a>
                    </div>
                </div>

                <?php if (!empty($success_msg)): ?>
                    <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm" role="alert">
                        <i class="fa-solid fa-circle-check me-2"></i> <?= htmlspecialchars($success_msg) ?>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_msg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm" role="alert">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i> <?= htmlspecialchars($error_msg) ?>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form action="edit_profile.php" method="POST" enctype="multipart/form-data">

                    <!-- شعار الشركة -->
                    <div class="text-center mb-4">
                        <?php if (!empty($display_logo_src)): ?>
                            <img src="<?= htmlspecialchars($display_logo_src) ?>" alt="Company Logo" class="profile-img-preview mb-3">
                        <?php else: ?>
                            <div class="profile-img-placeholder mb-3">
                                <?= strtoupper(substr($display_name !== '' ? $display_name : 'C', 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <label for="logo" class="form-label">
                                <i class="fa-solid fa-camera"></i> Upload / Change Company Logo
                            </label>
                            <input type="file" class="form-control w-75 mx-auto" id="logo" name="logo" accept="image/*">
                            <small class="form-text">Leave blank if you don't want to change the logo.</small>
                        </div>
                    </div>

                    <div class="row g-4">
                        <!-- Company Name -->
                        <div class="col-md-6">
                            <label for="company_name" class="form-label">
                                <i class="fa-solid fa-building"></i> Company Name
                            </label>
                            <input type="text" class="form-control" id="company_name" name="company_name" value="<?= htmlspecialchars($display_name) ?>" required>
                        </div>

                        <!-- Email -->
                        <div class="col-md-6">
                            <label for="email" class="form-label">
                                <i class="fa-solid fa-envelope"></i> Email Address
                            </label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($display_email) ?>" required>
                        </div>

                        <!-- Phone -->
                        <div class="col-md-6">
                            <label for="phone" class="form-label">
                                <i class="fa-solid fa-phone"></i> Phone Number
                            </label>
                            <input type="text" class="form-control" id="phone" name="phone" value="<?= htmlspecialchars($display_phone) ?>">
                        </div>

                        <!-- Location -->
                        <div class="col-md-6">
                            <label for="location" class="form-label">
                                <i class="fa-solid fa-location-dot"></i> Address / Location
                            </label>
                            <input type="text" class="form-control" id="location" name="location" value="<?= htmlspecialchars($display_location) ?>">
                        </div>

                        <!-- Website -->
                        <div class="col-12">
                            <label for="website" class="form-label">
                                <i class="fa-solid fa-globe"></i> Website
                            </label>
                            <input type="text" class="form-control" id="website" name="website" placeholder="https://example.com" value="<?= htmlspecialchars($display_website) ?>">
                        </div>

                        <!-- Description -->
                        <div class="col-12">
                            <label for="description" class="form-label">
                                <i class="fa-solid fa-align-left"></i> Company Description
                            </label>
                            <textarea class="form-control" id="description" name="description" rows="4" placeholder="Tell candidates about your company..."><?= htmlspecialchars($display_description) ?></textarea>
                        </div>

                        <!-- Change Password -->
                        <div class="col-12">
                            <label for="new_password" class="form-label">
                                <i class="fa-solid fa-lock"></i> Change Password (leave blank to keep current)
                            </label>
                            <input type="password" class="form-control" id="new_password" name="new_password" placeholder="******">
                        </div>
                    </div>

                    <!-- Save Changes Button -->
                    <div class="text-center mt-5">
                        <button type="submit" class="btn btn-save-custom">
                            <i class="fa-solid fa-floppy-disk me-2"></i> Save Changes
                        </button>
                    </div>
                </form>

            </div>

        </div>
    </div>
</div>

<?php
include_once "../includes/footer.php";
?>
