<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];

// Handle Password Change
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    
    $db->query("SELECT password FROM students WHERE id = :sid");
    $db->bind(':sid', $sid);
    $user = $db->single();
    
    if($user && password_verify($current, $user->password)) {
        if($new === $confirm) {
            if(strlen($new) >= 8) {
                $hashed = password_hash($new, PASSWORD_DEFAULT);
                $db->query("UPDATE students SET password = :p WHERE id = :sid");
                $db->bind(':p', $hashed);
                $db->bind(':sid', $sid);
                $db->execute();
                setFlashAndReload("Security credentials updated successfully.", "success");
            } else {
                setFlashAndReload("New password must be at least 8 characters.", "error");
            }
        } else {
            setFlashAndReload("Password confirmation mismatch.", "error");
        }
    } else {
        setFlashAndReload("Current credential verification failed.", "error");
    }
}

// Handle Contact Update
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_contact'])) {
    $phone   = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));

    // Phone lives on student_parents; address lives on student_contact.
    $db->query("UPDATE student_parents SET father_phone = :p WHERE student_id = :sid");
    $db->bind(':p', $phone);
    $db->bind(':sid', $sid);
    $db->execute();

    $db->query("SELECT id FROM student_contact WHERE student_id = :sid LIMIT 1");
    $db->bind(':sid', $sid);
    $exists = $db->single();

    if ($exists) {
        $db->query("UPDATE student_contact SET residential_address = :a WHERE student_id = :sid");
        $db->bind(':a', $address);
        $db->bind(':sid', $sid);
        $db->execute();
    } else {
        $db->query("INSERT INTO student_contact (student_id, residential_address) VALUES (:sid, :a)");
        $db->bind(':sid', $sid);
        $db->bind(':a', $address);
        $db->execute();
    }

    setFlashAndReload("Contact details updated successfully.", "success");
}

// Fetch Latest Meta (explicit aliases: joined * columns would shadow students fields)
$db->query("SELECT s.id, s.student_id, s.admission_no, s.first_name, s.middle_name, s.last_name,
                   s.gender, s.date_of_birth, s.passport, s.username, s.status, s.created_at,
                   TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name,
                   sa.class_id, sa.current_class, sa.arm, sa.current_session, sa.entry_class,
                   sa.admission_date, sa.boarding_type,
                   sp.parent_name, sp.parent_phone, sp.parent_relationship,
                   sp.father_name, sp.father_phone, sp.father_occupation,
                   sp.mother_name, sp.mother_phone, sp.mother_occupation,
                   sc.residential_address, sc.state_of_origin, sc.lga,
                   c.class_name
            FROM students s
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN student_parents sp ON s.id = sp.student_id
            LEFT JOIN student_contact sc ON s.id = sc.student_id
            LEFT JOIN classes c ON sa.class_id = c.id
            WHERE s.id = :sid
            LIMIT 1");
$db->bind(':sid', $sid);
$student = $db->single();

render_student_header("Settings");

student_page_header(
    'Account Settings',
    'Contact details and password management for your portal account.'
);
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    <div class="space-y-6">
        <div class="card m-0 text-center">
            <div class="w-16 h-16 bg-[#f7f8fa] rounded-full mx-auto flex items-center justify-center text-[#9aa3b0] mb-4">
                <i class="fas fa-shield-halved text-xl"></i>
            </div>
            <h3 class="m-0 mb-2">Locked by the School</h3>
            <p class="text-[12px] text-[#9aa3b0] m-0 leading-relaxed">
                Core academic, class and identity records are managed by the school registry.
            </p>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-4">Identity</h3>
            <div class="space-y-3">
                <div class="flex justify-between items-center gap-3 text-[13px]">
                    <span class="text-[#9aa3b0]">Admission No.</span>
                    <span class="text-[#3a4250] font-semibold"><?php echo htmlspecialchars((string) ($student->username ?? '—'), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="flex justify-between items-center gap-3 text-[13px]">
                    <span class="text-[#9aa3b0]">Class</span>
                    <span class="text-[#3a4250] font-semibold"><?php echo htmlspecialchars((string) ($student->class_name ?? '—'), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="lg:col-span-2 space-y-6">

        <div class="card m-0">
            <h3 class="m-0 mb-4 flex items-center gap-2">
                <i class="fas fa-lock text-brand-blue text-sm"></i> Change Password
            </h3>
            <form action="" method="POST">
                <div class="mb-4">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Current Password</label>
                    <input type="password" name="current_password" required placeholder="••••••••"
                           class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">New Password</label>
                        <input type="password" name="new_password" required placeholder="Min. 8 characters"
                               class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Confirm New Password</label>
                        <input type="password" name="confirm_password" required placeholder="Re-enter password"
                               class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all">
                    </div>
                </div>
                <button type="submit" name="update_password"
                        class="w-full text-white py-3 rounded-xl text-sm font-semibold transition-all shadow-sm" style="background:var(--brand-blue);">
                    Update Password
                </button>
            </form>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-4 flex items-center gap-2">
                <i class="fas fa-location-dot text-brand-blue text-sm"></i> Contact Details
            </h3>
            <form action="" method="POST">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Guardian Phone</label>
                        <input type="text" name="phone" value="<?php echo htmlspecialchars((string) ($student->father_phone ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                               class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">School Email (locked)</label>
                        <div class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#9aa3b0]">
                            <?php echo htmlspecialchars((string) ($student->username ?? ''), ENT_QUOTES, 'UTF-8'); ?>@ogwnps.edu.ng
                        </div>
                    </div>
                </div>
                <div class="mb-5">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Home Address</label>
                    <textarea name="address" rows="3"
                              class="w-full bg-[#f7f8fa] border border-[#E6E8EC] rounded-xl px-4 py-3 text-[13px] text-[#3a4250] outline-none focus:border-brand-blue transition-all resize-none"><?php echo htmlspecialchars((string) ($student->residential_address ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <button type="submit" name="update_contact"
                        class="w-full py-3 rounded-xl text-sm font-semibold bg-white border border-[#E6E8EC] text-[#3a4250] hover:bg-slate-50 transition-all">
                    Update Contact Details
                </button>
            </form>
        </div>

    </div>
</div>

<?php render_student_footer(); ?>
