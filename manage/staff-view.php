<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once 'layout.php';

confirmAdminLogin();

if (!isset($_GET['uuid'])) {
    redirect('/manage/staff', 'No staff specified.', 'error');
}

$db = new Database();
$db->query("SELECT * FROM staff WHERE uuid = :uuid");
$db->bind(':uuid', $_GET['uuid']);
$member = $db->single();

if (!$member) {
    redirect('/manage/staff', 'Staff not found.', 'error');
}

// Handle Subject Assignment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_subject'])) {
    $subId = $_POST['subject_id'];
    $db->query("INSERT IGNORE INTO staff_subjects (staff_id, subject_id) VALUES (:stid, :subid)");
    $db->bind(':stid', $member->id);
    $db->bind(':subid', $subId);
    $db->execute();
    redirect(adminManageUrl('staff-view', (string) $_GET['uuid']), 'Subject assigned.');
}

// Fetch assigned subjects
$db->query("SELECT s.* FROM subjects s JOIN staff_subjects ss ON s.id = ss.subject_id WHERE ss.staff_id = :stid");
$db->bind(':stid', $member->id);
$assignedSubjects = $db->resultSet();

// Fetch all subjects for dropdown
$db->query("SELECT * FROM subjects");
$allSubjects = $db->resultSet();

render_header("Staff Profile: " . $member->full_name);
?>

<div class="container mx-auto px-6 py-12">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-12 gap-6">
        <div class="flex items-center space-x-6">
            <div class="w-24 h-24 rounded-3xl bg-primary/10 border border-white/5 flex items-center justify-center">
                <i data-lucide="user-check" class="w-12 h-12 text-primary"></i>
            </div>
            <div>
                <h1 class="text-4xl font-semibold text-white"><?php echo $member->full_name; ?></h1>
                <div class="flex items-center space-x-4 mt-2">
                    <span class="text-sm font-mono text-slate-500 "><?php echo $member->staff_id; ?></span>
                    <span class="h-1 w-1 bg-slate-700 rounded-full"></span>
                    <span class="text-sm font-medium text-primary "><?php echo $member->designation ?: 'Staff'; ?></span>
                </div>
            </div>
        </div>
        <div class="flex space-x-3">
            <a href="<?php echo adminManageUrl('staff-edit', $member->uuid); ?>" class="px-6 py-3 bg-white/5 hover:bg-white/10 rounded-xl font-medium transition-all border border-white/10">
                Edit Staff
            </a>
            <button class="px-6 h-[45px] bg-red-500/10 text-red-500 hover:bg-red-500/20 rounded-xl font-medium transition-all border border-red-500/20">
                Deactivate
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- Profile Info -->
        <div class="lg:col-span-1 space-y-8">
            <div class="glass p-8 rounded-[2rem] border border-white/5">
                <h3 class="text-lg font-medium mb-6 flex items-center">
                    <i data-lucide="info" class="text-primary mr-2 w-5 h-5"></i>
                    Basic Information
                </h3>
                <div class="space-y-6">
                    <div>
                        <p class="text-xs text-slate-500 font-medium mb-1">Email</p>
                        <p class="text-white"><?php echo $member->email; ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500 font-medium mb-1">Phone</p>
                        <p class="text-white"><?php echo $member->phone ?: 'Not provided'; ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500 font-medium mb-1">Department</p>
                        <p class="text-white"><?php echo $member->department ?: 'N/A'; ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500 font-medium mb-1">Date Joined</p>
                        <p class="text-white"><?php echo date('M d, Y', strtotime($member->created_at)); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assignments & Activities -->
        <div class="lg:col-span-2 space-y-8">
            <!-- Subjects Handled -->
            <div class="glass p-8 rounded-[2.5rem] border border-white/5">
                <div class="flex justify-between items-center mb-8">
                    <h3 class="text-xl font-semibold italic">Subjects <span class="text-primary NOT-italic opacity-50">Handled</span></h3>
                    <button onclick="document.getElementById('assign-modal').classList.remove('hidden')" class="text-xs font-medium text-primary hover:underline h-[45px]">+ Assign New</button>
                </div>
                
                <div class="flex flex-wrap gap-4">
                    <?php if(empty($assignedSubjects)): ?>
                        <p class="text-slate-500 text-sm">No subjects assigned yet.</p>
                    <?php else: ?>
                        <?php foreach($assignedSubjects as $sub): ?>
                        <div class="flex items-center space-x-3 bg-white/5 border border-white/10 px-4 py-2 rounded-xl">
                            <i data-lucide="book-open" class="w-4 h-4 text-primary"></i>
                            <span class="text-sm font-medium "><?php echo $sub->subject_name; ?></span>
                            <button class="text-slate-600 hover:text-red-500 h-[45px]"><i data-lucide="x" class="w-3 h-3"></i></button>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="glass p-8 rounded-[2.5rem] border border-white/5">
                <h3 class="text-xl font-semibold italic mb-8">Recent <span class="text-secondary NOT-italic opacity-50">Activity</span></h3>
                <div class="space-y-6">
                    <div class="flex items-start space-x-4 p-4 bg-white/[0.02] rounded-2xl">
                        <div class="w-10 h-10 bg-green-500/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i data-lucide="check-square" class="text-green-500 w-5 h-5"></i>
                        </div>
                        <div>
                            <p class="text-sm text-white">Marked attendance for JSS 1 Gold</p>
                            <p class="text-[10px] text-slate-600 mt-1">2 hours ago</p>
                        </div>
                    </div>
                    <div class="flex items-start space-x-4 p-4 bg-white/[0.02] rounded-2xl">
                        <div class="w-10 h-10 bg-blue-500/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i data-lucide="file-up" class="text-blue-500 w-5 h-5"></i>
                        </div>
                        <div>
                            <p class="text-sm text-white">Uploaded Mid-term results for Mathematics</p>
                            <p class="text-[10px] text-slate-600 mt-1">Yesterday at 14:20</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Assign Subject Modal (Simple overlay) -->
<div id="assign-modal" class="hidden fixed inset-0 z-[100] flex items-center justify-center bg-black/80 backdrop-blur-sm p-6">
    <div class="glass max-w-sm w-full p-8 rounded-[2rem] border border-white/10 shadow-2xl">
        <h3 class="text-xl font-medium mb-6">Assign Subject</h3>
        <form action="" method="POST" class="space-y-6">
            <div class="space-y-2">
                <label class="text-xs text-slate-500 font-medium ">Select Subject</label>
                <select name="subject_id" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white appearance-none border-primary/20 h-[45px]">
                    <?php foreach($allSubjects as $sub): ?>
                        <option value="<?php echo $sub->id; ?>" class="bg-dark"><?php echo $sub->subject_name; ?> (<?php echo $sub->subject_code; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="document.getElementById('assign-modal').classList.add('hidden')" class="flex-grow bg-white/5 h-[45px] rounded-xl text-sm font-medium ">Cancel</button>
                <button type="submit" name="assign_subject" class="flex-grow bg-primary h-[45px] rounded-xl text-sm font-medium shadow-lg shadow-primary/20">Assign</button>
            </div>
        </form>
    </div>
</div>

<?php render_footer(); ?>
