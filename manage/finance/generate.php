<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Generation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['run_generation'])) {
    $classId = $_POST['class_id'];
    $structureId = $_POST['structure_id'];
    
    // Fetch Structure Details
    $db->query("SELECT * FROM fee_structures WHERE id = :sid");
    $db->bind(':sid', $structureId);
    $structure = $db->single();
    
    if (!$structure) { redirect('/manage/finance/generate', 'Invalid structure .', 'error'); }

    // Fetch Students in Class
    $db->query("SELECT id FROM students WHERE id IN (SELECT student_id FROM student_academic WHERE current_class = (SELECT class_name FROM classes WHERE id = :cid) AND arm = (SELECT arm FROM classes WHERE id = :cid))");
    $db->bind(':cid', $classId);
    $students = $db->resultSet();
    
    $count = 0;
    foreach($students as $st) {
        // Check if ledger already exists for this term/session
        $db->query("SELECT id FROM student_fees_ledger WHERE student_id = :sid AND structure_id = :struc");
        $db->bind(':sid', $st->id); $db->bind(':struc', $structureId);
        if(!$db->single()) {
            $db->query("INSERT INTO student_fees_ledger (uuid, student_id, structure_id, total_due, balance) VALUES (:uuid, :sid, :struc, :due, :bal)");
            $db->bind(':uuid', app_uuid());
            $db->bind(':sid', $st->id); $db->bind(':struc', $structureId);
            $db->bind(':due', $structure->total_amount); $db->bind(':bal', $structure->total_amount);
            $db->execute();
            $count++;
        }
    }
    
    logActivity('admin', $_SESSION['admin_id'], "Generated fees for $count students in class ID $classId");
    $_SESSION['flash_msg'] = "Fees added for $count students.";
    $_SESSION['flash_type'] = "success";
    redirect('/manage/finance');
}

// Fetch Classes with existing structures
$db->query("SELECT fs.*, c.class_name, c.arm 
            FROM fee_structures fs 
            JOIN classes c ON fs.class_id = c.id 
            ORDER BY c.class_name ASC");
$options = $db->resultSet();

render_header("Generate Fees");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="/manage/finance" class="w-9 h-9 bg-white border border-brand-border rounded-lg flex items-center justify-center text-[#9aa3b0] hover:text-brand-blue hover:border-brand-blue transition-colors no-underline shrink-0">
                <i class="fas fa-arrow-left text-xs"></i>
            </a>
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Generate Fees</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Add the term's fees to every student in a class.</p>
            </div>
        </div>
    </div>

    <div class="max-w-2xl mx-auto">
        <div class="card">
            <div class="flex items-center gap-3 mb-1">
                <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background:#eef6f0; color:var(--brand-blue);">
                    <i class="fas fa-file-invoice-dollar text-sm"></i>
                </div>
                <div>
                    <h3 class="m-0 text-[15px] font-semibold text-[#3a4250]">Choose a fee structure</h3>
                    <p class="m-0 text-[12px] text-[#9aa3b0]">Fees will be added for every student in that class.</p>
                </div>
            </div>

            <form action="" method="POST" class="mt-5 space-y-4">
                <div>
                    <label class="block text-[12px] font-semibold text-[#5a6678] mb-1.5">Fee structure</label>
                    <select name="structure_id" required>
                        <option value="">Select a fee structure</option>
                        <?php foreach($options as $o): ?>
                        <option value="<?php echo $o->id; ?>" data-class="<?php echo $o->class_id; ?>"><?php echo htmlspecialchars($o->class_name . ' ' . $o->arm); ?> — <?php echo htmlspecialchars($o->term); ?> (₦<?php echo number_format($o->total_amount, 0); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <input type="hidden" name="class_id" id="class_id_input">

                <button type="submit" name="run_generation" class="btn-view" style="width:100%; justify-content:center;">
                    <i class="fas fa-plus"></i> Generate fees
                </button>
            </form>
        </div>

        <div class="card mt-4" style="display:flex; gap:14px; align-items:flex-start;">
            <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background:#fdf6e3; color:#b57f00;">
                <i class="fas fa-circle-info text-sm"></i>
            </div>
            <div>
                <h4 class="m-0 text-[13px] font-semibold text-[#3a4250]">Safe to run more than once</h4>
                <p class="m-0 mt-1 text-[12px] text-[#9aa3b0]">Students who already have fees for this structure are skipped, so nobody is charged twice.</p>
            </div>
        </div>
    </div>
</div>

<script>
    document.querySelector('select[name="structure_id"]').addEventListener('change', function() {
        const selected = this.options[this.selectedIndex];
        document.getElementById('class_id_input').value = selected.getAttribute('data-class');
    });
</script>

<?php render_footer(); ?>
