<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Fetch Existing Profile
$db->query("SELECT s.*, sc.phone, sc.residential_address, sc.state_of_origin, sc.lga, 
                   sed.highest_qualification, sed.institution_attended, sed.year_graduated, 
                   sed.course_of_study, sed.certifications
            FROM staff s
            LEFT JOIN staff_contact sc ON s.id = sc.staff_id
            LEFT JOIN staff_education sed ON s.id = sed.staff_id
            WHERE s.id = :id");
$db->bind(':id', $staff_id);
$p = $db->single();

if (!$p) {
    header("Location: ./");
    exit();
}

// Handle Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_profile'])) {
    $db->beginTransaction();
    try {
        // 1. Update Staff Core
        $db->query("UPDATE staff SET first_name = :f, last_name = :l, marital_status = :m WHERE id = :id");
        $db->bind(':f', trim($_POST['first_name'] ?? ''));
        $db->bind(':l', trim($_POST['last_name'] ?? ''));
        $db->bind(':m', trim($_POST['marital_status'] ?? 'Single'));
        $db->bind(':id', $staff_id);
        $db->execute();

        // 2. Update Contact
        $db->query("INSERT INTO staff_contact (staff_id, phone, residential_address) 
                    VALUES (:id, :ph, :addr) 
                    ON DUPLICATE KEY UPDATE phone = :ph, residential_address = :addr");
        $db->bind(':id', $staff_id);
        $db->bind(':ph', trim($_POST['phone'] ?? ''));
        $db->bind(':addr', trim($_POST['address'] ?? ''));
        $db->execute();

        // 3. Update Education/Skills
        $db->query("INSERT INTO staff_education (staff_id, highest_qualification, institution_attended) 
                    VALUES (:id, :hq, :inst) 
                    ON DUPLICATE KEY UPDATE highest_qualification = :hq, institution_attended = :inst");
        $db->bind(':id', $staff_id);
        $db->bind(':hq', trim($_POST['qualification'] ?? ''));
        $db->bind(':inst', trim($_POST['institution'] ?? ''));
        $db->execute();

        $db->commit();
        $_SESSION['staff_name'] = trim($_POST['first_name'] . ' ' . $_POST['last_name']);
        setFlashAndReload("Educator profile updated successfully!", "success", "./");
    } catch (Exception $e) {
        $db->rollBack();
        setFlashAndReload("Update Failed: " . $e->getMessage(), "error");
    }
}

render_header("Edit Profile");
?>

<!-- Header -->
<?php staff_page_header(
    'Edit Educator Profile',
    'Keep your personal contact records and academic credentials accurate.',
    '<a href="/staff/profile" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Back to Profile</a>'
); ?>

<form action="" method="POST" class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Personal Information Card -->
        <div class="lg:col-span-2 bg-white rounded-2xl border border-[#E6E8EC] p-6 shadow-sm space-y-6">
            <div class="flex items-center gap-3 pb-4 border-b border-[#E6E8EC]">
                <div class="w-9 h-9 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center">
                    <i class="fas fa-user w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-serif text-base font-semibold text-brand-blue">Personal & Contact Details</h3>
                    <p class="text-xs text-slate-500">Essential educator biographical profile</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">First Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="first_name" required value="<?php echo htmlspecialchars($p->first_name ?? ''); ?>"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Last Name (Surname) <span class="text-rose-500">*</span></label>
                    <input type="text" name="last_name" required value="<?php echo htmlspecialchars($p->last_name ?? ''); ?>"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Phone Number</label>
                    <input type="text" name="phone" value="<?php echo htmlspecialchars($p->phone ?? ''); ?>"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Marital Status</label>
                    <select name="marital_status" class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                        <option value="Single" <?php echo (($p->marital_status ?? '') == 'Single') ? 'selected' : ''; ?>>Single</option>
                        <option value="Married" <?php echo (($p->marital_status ?? '') == 'Married') ? 'selected' : ''; ?>>Married</option>
                        <option value="Divorced" <?php echo (($p->marital_status ?? '') == 'Divorced') ? 'selected' : ''; ?>>Divorced</option>
                        <option value="Widowed" <?php echo (($p->marital_status ?? '') == 'Widowed') ? 'selected' : ''; ?>>Widowed</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Residential Address</label>
                <textarea name="address" rows="3" class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-3 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all resize-y"><?php echo htmlspecialchars($p->residential_address ?? ''); ?></textarea>
            </div>
        </div>

        <!-- Sidebar / Qualifications & Submit -->
        <div class="space-y-6">
            <div class="bg-white rounded-2xl border border-[#E6E8EC] p-6 shadow-sm space-y-4">
                <div class="flex items-center gap-3 pb-3 border-b border-[#E6E8EC]">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                        <i class="fas fa-graduation-cap w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="font-serif text-sm font-semibold text-brand-blue">Qualifications</h3>
                        <p class="text-[11px] text-slate-500">Degree & Alma Mater</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Highest Qualification</label>
                    <input type="text" name="qualification" placeholder="e.g. B.Ed English, B.Sc Mathematics"
                           value="<?php echo htmlspecialchars($p->highest_qualification ?? ''); ?>"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Institution Attended</label>
                    <input type="text" name="institution" placeholder="e.g. University of Benin"
                           value="<?php echo htmlspecialchars($p->institution_attended ?? ''); ?>"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                </div>
            </div>

            <div class="card">
                <button type="submit" name="save_profile"
                        class="w-full inline-flex items-center justify-center gap-2 px-6 py-3 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                    <i class="fas fa-floppy-disk w-4 h-4 text-brand-gold"></i>
                    <span>Save Profile Changes</span>
                </button>
            </div>
        </div>
    </div>
</form>

<?php render_footer(); ?>
