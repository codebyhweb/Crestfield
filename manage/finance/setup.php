<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle New Category
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_category'])) {
    $name = trim($_POST['category_name'] ?? '');
    if (!empty($name)) {
        $db->query("INSERT INTO fee_categories (category_name) VALUES (:name)");
        $db->bind(':name', $name);
        if ($db->execute()) {
            setFlashAndReload("Fee category '$name' established successfully!", "success", "/manage/finance/setup");
        } else {
            setFlashAndReload("Failed to establish fee category.", "error", "/manage/finance/setup");
        }
    }
}

// Handle New Structure
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_structure'])) {
    $classIds = $_POST['class_ids'] ?? [];
    $term = $_POST['term'] ?? activeTerm();
    $session = $_POST['session'] ?? activeSession();

    if (empty($classIds)) {
        setFlashAndReload("Please select at least one class to apply this fee structure.", "error", "/manage/finance/setup");
    } else {
        $createdCount = 0;
        foreach ($classIds as $classId) {
            // Check if already exists
            $db->query("SELECT id FROM fee_structures WHERE class_id = :cid AND term = :term AND session = :sess");
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
            $existing = $db->single();

            if ($existing) continue; // Skip existing to prevent duplicates

            $db->query("INSERT INTO fee_structures (class_id, term, session) VALUES (:cid, :term, :sess)");
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
            if ($db->execute()) {
                $sid = $db->lastInsertId();

                // Add line items
                $total = 0;
                if (isset($_POST['amounts'])) {
                    foreach ($_POST['amounts'] as $catId => $amt) {
                        $amtVal = (float)$amt;
                        if ($amtVal > 0) {
                            $db->query("INSERT INTO fee_structure_items (structure_id, category_id, amount) VALUES (:sid, :cid, :amt)");
                            $db->bind(':sid', $sid);
                            $db->bind(':cid', $catId);
                            $db->bind(':amt', $amtVal);
                            $db->execute();
                            $total += $amtVal;
                        }
                    }
                }

                // Update total
                $db->query("UPDATE fee_structures SET total_amount = :total WHERE id = :sid");
                $db->bind(':total', $total);
                $db->bind(':sid', $sid);
                $db->execute();
                $createdCount++;
            }
        }

        $_SESSION['flash_msg'] = "Fee structures successfully established for $createdCount class(es).";
        $_SESSION['flash_type'] = "success";
        redirect('/manage/finance/setup');
    }
}

// Fetch Data
$db->query("SELECT * FROM fee_categories ORDER BY category_name ASC");
$categories = $db->resultSet() ?: [];

$db->query("SELECT fs.*, c.class_name, c.arm 
            FROM fee_structures fs 
            JOIN classes c ON fs.class_id = c.id 
            ORDER BY c.class_name ASC, fs.term ASC");
$structures = $db->resultSet() ?: [];

$classes = getFilteredClasses();

render_header("Fee Structure Setup");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Fee Structure Configuration
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Set up fee templates, term fees and breakdowns.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/finance" class="inline-flex items-center gap-2 px-3.5 h-[40px] rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Finance
            </a>
            <a href="/manage/finance/collect" class="inline-flex items-center gap-2 bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold px-4 h-[40px] rounded-xl shadow transition-all">
                <i class="fas fa-cash-register text-xs text-[#FDC801]"></i> Payment Terminal
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- LEFT 8 COLS: ESTABLISH NEW STRUCTURE -->
        <div class="lg:col-span-8">
            <div class="card p-6 shadow-sm mb-0">
                <div class="flex items-center gap-3 pb-4 mb-6 border-b border-[#E6E8EC]">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-[#006808] flex items-center justify-center font-bold text-sm border border-emerald-100">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">New Fee Schedule Template</h3>
                        <p class="text-xs text-slate-400 m-0">Calibrate category line items and apply across targeted classes.</p>
                    </div>
                </div>

                <form action="" method="POST" class="space-y-6">
                    
                    <!-- Term & Cycle Selectors -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="space-y-1">
                            <label class="font-semibold text-xs text-slate-700">Academic Term <span class="text-red-500">*</span></label>
                            <select name="term" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-800 h-[40px] outline-none" required>
                                <option value="First Term" <?php echo activeTerm() === 'First Term' ? 'selected' : ''; ?>>First Term</option>
                                <option value="Second Term" <?php echo activeTerm() === 'Second Term' ? 'selected' : ''; ?>>Second Term</option>
                                <option value="Third Term" <?php echo activeTerm() === 'Third Term' ? 'selected' : ''; ?>>Third Term</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="font-semibold text-xs text-slate-700">Academic Session</label>
                            <input type="text" name="session" value="<?php echo htmlspecialchars(activeSession()); ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-mono font-bold text-slate-800 h-[40px] outline-none" readonly>
                        </div>
                    </div>

                    <!-- Target Classes Checklist -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="font-semibold text-xs text-slate-700">Target Classes <span class="text-red-500">*</span></label>
                            <button type="button" onclick="toggleAllClasses()" class="text-xs font-semibold text-brand-blue hover:underline cursor-pointer">
                                Select / Deselect All
                            </button>
                        </div>
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 max-h-48 overflow-y-auto grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <?php foreach ($classes as $c): ?>
                                <label class="flex items-center gap-2 p-2 rounded-lg bg-white border border-slate-200 hover:border-brand-blue text-xs font-semibold text-slate-700 cursor-pointer transition-all">
                                    <input type="checkbox" name="class_ids[]" value="<?php echo $c->id; ?>" class="class-checkbox w-4 h-4 rounded text-brand-blue focus:ring-0">
                                    <span class="truncate"><?php echo htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : '')); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Line Item Amounts -->
                    <div class="space-y-3 pt-2">
                        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                            <label class="font-bold text-xs uppercase tracking-wider text-slate-700">Category Line Items (NGN)</label>
                            <span class="text-[11px] text-slate-400">Leave 0 or blank for uncharged categories</span>
                        </div>

                        <?php if (empty($categories)): ?>
                            <div class="p-6 text-center text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                                No fee categories created yet. Add categories on the right sidebar first.
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <?php foreach ($categories as $cat): ?>
                                    <div class="p-3 rounded-xl border border-slate-200 bg-white hover:border-slate-300 transition-all flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <span class="text-xs font-bold text-slate-800 block truncate"><?php echo htmlspecialchars($cat->category_name); ?></span>
                                            <span class="text-[10px] text-slate-400">Fixed rate</span>
                                        </div>
                                        <div class="relative w-36 shrink-0">
                                            <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400 pointer-events-none">₦</span>
                                            <input type="number" step="100" min="0" name="amounts[<?php echo $cat->id; ?>]" placeholder="0" class="w-full bg-slate-50 border border-slate-200 rounded-lg pl-6 pr-2 py-1.5 text-xs font-mono font-bold text-slate-800 outline-none focus:border-brand-blue focus:bg-white text-right">
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pt-4 border-t border-slate-100">
                        <button type="submit" name="create_structure" class="w-full inline-flex items-center justify-center gap-2 bg-brand-blue hover:bg-brand-blue/90 text-white font-semibold text-xs h-[44px] rounded-xl shadow transition-all cursor-pointer">
                            <i class="fas fa-save text-[#FDC801]"></i> Commit Fee Schedule
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- RIGHT 4 COLS: CATEGORIES & ACTIVE STRUCTURES -->
        <div class="lg:col-span-4 space-y-5">
            
            <!-- Fee Categories Manager -->
            <div class="card p-5 mb-0">
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                        Fee Categories
                    </h3>
                    <button type="button" onclick="document.getElementById('newCatBox').classList.toggle('hidden')" class="w-7 h-7 rounded-lg bg-slate-100 text-brand-blue hover:bg-slate-200 flex items-center justify-center text-xs transition-all cursor-pointer" title="Add New Category">
                        <i class="fas fa-plus"></i>
                    </button>
                </div>

                <!-- Add Category Toggle Form -->
                <div id="newCatBox" class="hidden mb-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <form action="" method="POST" class="space-y-2">
                        <label class="text-[11px] font-semibold text-slate-600 block">Category Title</label>
                        <input type="text" name="category_name" placeholder="e.g. Science Lab Levy" class="w-full bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-800 outline-none focus:border-brand-blue" required>
                        <button type="submit" name="add_category" class="w-full bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold py-1.5 rounded-lg transition-all cursor-pointer">
                            Add Category
                        </button>
                    </form>
                </div>

                <div class="flex flex-wrap gap-1.5">
                    <?php foreach ($categories as $cat): ?>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                            <i class="fas fa-tag text-[9px] text-slate-400"></i>
                            <?php echo htmlspecialchars($cat->category_name); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Active Fee Schedules Registry -->
            <div class="card p-5 mb-0">
                <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0" style="font-family:'Marcellus',serif;">
                        Active Class Schedules
                    </h3>
                    <span class="pill pill-info"><?php echo count($structures); ?> Configured</span>
                </div>

                <div class="space-y-2.5 max-h-[380px] overflow-y-auto pr-1">
                    <?php if (empty($structures)): ?>
                        <div class="py-8 text-center text-xs text-slate-400">
                            No active structures established.
                        </div>
                    <?php else: ?>
                        <?php foreach ($structures as $s): ?>
                        <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-white transition-all">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-slate-800"><?php echo htmlspecialchars($s->class_name . ($s->arm ? ' ' . $s->arm : '')); ?></span>
                                <span class="text-[10px] font-semibold text-slate-500 px-1.5 py-0.5 rounded bg-slate-200/70"><?php echo htmlspecialchars($s->term); ?></span>
                            </div>
                            <div class="flex items-baseline justify-between mt-1.5">
                                <span class="text-xs font-bold text-[#006808] font-mono">
                                    ₦<?php echo number_format($s->total_amount, 2); ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($s->session); ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </div>

</div>

<script>
function toggleAllClasses() {
    const checkboxes = document.querySelectorAll('.class-checkbox');
    const allChecked = Array.from(checkboxes).every(cb => cb.checked);
    checkboxes.forEach(cb => cb.checked = !allChecked);
}
</script>

<?php render_footer(); ?>
