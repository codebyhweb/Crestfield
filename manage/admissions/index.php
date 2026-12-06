<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status'])) {
    $appId     = (int) ($_POST['app_id'] ?? 0);
    $newStatus = trim((string) ($_POST['new_status'] ?? ''));
    $remarks   = trim((string) ($_POST['remarks'] ?? ''));

    $allowedStatuses = ['Pending', 'Approved', 'Rejected', 'Waitlisted'];

    if ($appId <= 0) {
        setFlashAndReload('That application could not be identified. Please try again.', 'error', '/manage/admissions');
    }
    /*
     * The review form used to render an EMPTY, unclosed <select>, so the browser
     * submitted an empty status and the ENUM column rejected it — the whole
     * "Review & Update" action failed with an error. Validate here so a missing
     * or forged value shows a plain message instead of a database error.
     */
    if (!in_array($newStatus, $allowedStatuses, true)) {
        setFlashAndReload('Please choose a valid status (Pending, Approved, Rejected or Waitlisted).', 'error', '/manage/admissions');
    }

    try {
        $db->query("UPDATE admissions SET status = :st, reviewed_by = :rb, reviewed_at = NOW(), remarks = :rem WHERE id = :id");
        $db->bind(':st', $newStatus);
        $db->bind(':rb', $_SESSION['admin_id']);
        $db->bind(':rem', $remarks);
        $db->bind(':id', $appId);
        $db->execute();

        logActivity('Admin', $_SESSION['admin_id'], "Updated admission #$appId to $newStatus", 'Admissions');

        $_SESSION['flash_msg'] = "Application #$appId updated to $newStatus";
        $_SESSION['flash_type'] = "success";
    } catch (Throwable $e) {
        error_log('[manage/admissions] status update failed: ' . $e->getMessage());
        $_SESSION['flash_msg'] = 'Could not update that application. Please try again.';
        $_SESSION['flash_type'] = 'error';
    }
    header("Location: /manage/admissions");
    exit();
}

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$filter = $_GET['filter'] ?? 'all';
$where = '';
if ($filter !== 'all') {
    $where = "WHERE status = :filter";
}

$db->query("SELECT COUNT(*) as total FROM admissions $where");
if ($filter !== 'all') $db->bind(':filter', $filter);
$total = $db->single()->total;
$totalPages = ceil($total / $perPage);

$db->query("SELECT * FROM admissions $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
if ($filter !== 'all') $db->bind(':filter', $filter);
$applications = $db->resultSet();

render_header("Admission Applications");
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h2 class="m-0 text-xl font-bold leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Admission Applications</h2>
            <p class="m-0 mt-1 text-[13px] text-[#9aa3b0]">Review and act on student admission applications.</p>
        </div>
        <span class="pill pill-blue shrink-0">
            <i class="fas fa-users text-[10px]"></i> <?php echo (int) $total; ?> total
        </span>
    </div>

    <!-- Filters -->
    <div class="flex flex-wrap items-center gap-2">
        <?php
        $filters = [
            'all'        => 'All',
            'Pending'    => 'Pending',
            'Approved'   => 'Approved',
            'Rejected'   => 'Rejected',
            'Waitlisted' => 'Waitlisted',
        ];
        foreach ($filters as $key => $label):
            $active = ($filter === $key);
        ?>
            <a href="?filter=<?php echo urlencode($key); ?>"
               class="px-3.5 py-2 rounded-lg text-[13px] font-semibold no-underline whitespace-nowrap transition-colors <?php echo $active
                    ? 'bg-brand-blue text-white'
                    : 'bg-white border border-brand-border text-[#5a6678] hover:text-brand-blue hover:border-brand-blue'; ?>">
                <?php echo $label; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($applications)): ?>
    <div class="card m-0 text-center" style="padding:48px 24px;">
        <i class="fas fa-inbox" style="font-size:28px; display:block; margin-bottom:12px; color:#c7cdd6;"></i>
        <h3 class="m-0 mb-1 text-[15px] font-semibold text-[#3a4250]">No Applications Found</h3>
        <p class="text-sm text-slate-400">There are no admission applications matching the current filter.</p>
    </div>
    <?php else: ?>
    <div class="space-y-4">
        <?php foreach ($applications as $app): 
            $statusColors = [
                'Pending' => 'bg-yellow-50 text-yellow-700 border-yellow-200',
                'Approved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'Rejected' => 'bg-red-50 text-red-700 border-red-200',
                'Waitlisted' => 'bg-blue-50 text-blue-700 border-blue-200',
            ];
            $sc = $statusColors[$app->status] ?? $statusColors['Pending'];
        ?>
        <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm hover:border-primary/20 transition-all">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="flex items-start gap-5">
                    <div class="w-12 h-12 bg-primary/5 rounded-xl flex items-center justify-center flex-shrink-0 border border-primary/10">
                        <i class="fas fa-user w-5 h-5" style="color:var(--brand-blue);"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-3 flex-wrap mb-1">
                            <h3 class="text-lg font-medium text-slate-900"><?php echo htmlspecialchars($app->last_name . ' ' . $app->first_name); ?></h3>
                            <span class="text-[10px] font-medium px-3 py-1 rounded-full border <?php echo $sc; ?>"><?php echo htmlspecialchars($app->status); ?></span>
                        </div>
                        <p class="text-sm text-slate-500"><?php echo htmlspecialchars($app->intended_class); ?> · <?php echo htmlspecialchars($app->gender); ?></p>
                        <div class="flex flex-wrap gap-4 mt-2 text-xs text-slate-400">
                            <span><i class="fas fa-hashtag"></i> <?php echo htmlspecialchars($app->application_no); ?></span>
                            <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($app->parent_email); ?></span>
                            <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($app->parent_phone); ?></span>
                            <span><i class="fas fa-calendar"></i> <?php echo date('d M Y', strtotime($app->created_at)); ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="flex-shrink-0 flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <button onclick="openReviewModal(<?php echo (int) $app->id; ?>, '<?php echo htmlspecialchars($app->status, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars((string) ($app->remarks ?? ''), ENT_QUOTES, 'UTF-8'); ?>')" class="px-5 py-2.5 bg-primary hover:bg-primary/90 text-white rounded-15 text-[10px] font-medium tracking-wider transition-all shadow-sm">
                        Review &amp; Update
                    </button>
                    <a href="/manage/students/add?from_application=<?php echo (int) $app->id; ?>" class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 bg-white border border-brand-border text-brand-blue rounded-15 text-[10px] font-medium tracking-wider no-underline hover:border-brand-blue transition-all">
                        <i class="fas fa-user-plus"></i> Admit
                    </a>
                </div>
            </div>
            
            <?php if ($app->remarks): ?>
            <div class="mt-4 pt-4 border-t border-slate-100">
                <p class="text-xs text-slate-500"><span class="font-semibold text-slate-600">Remarks:</span> <?php echo nl2br(htmlspecialchars($app->remarks)); ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if ($totalPages > 1): ?>
    <div class="flex justify-center gap-2">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?filter=<?php echo $filter; ?>&page=<?php echo $i; ?>" class="px-4 py-2.5 rounded-15 text-xs font-medium tracking-wider transition-all <?php echo $i === $page ? 'bg-primary text-white shadow-sm' : 'bg-white border border-slate-100 text-slate-500 hover:text-primary shadow-sm'; ?>">
            <?php echo $i; ?>
        </a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Review Modal -->
<div id="review-modal" class="fixed inset-0 z-[999] hidden items-center justify-center bg-black/40 p-6">
    <div class="bg-white max-w-lg w-full rounded-15 p-8 border border-slate-100 shadow-xl max-h-[90vh] overflow-y-auto">
        <h3 class="text-lg font-medium text-slate-900 mb-6">Update Application</h3>
        <form method="POST" class="space-y-5">
            <input type="hidden" name="app_id" id="modal-app-id">
            
            <div class="space-y-1.5">
                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Status</label>
                <select name="new_status" id="modal-status" required class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all h-[45px]">
                    <option value="Pending">Pending</option>
                    <option value="Approved">Approved</option>
                    <option value="Rejected">Rejected</option>
                    <option value="Waitlisted">Waitlisted</option>
                </select>
            </div>
            
            <div class="space-y-1.5">
                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Remarks (Optional)</label>
                <textarea name="remarks" id="modal-remarks" rows="4" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all resize-none" placeholder="Additional notes..."></textarea>
            </div>
            
            <div class="flex gap-3">
                <button type="submit" name="update_status" class="flex-1 bg-primary hover:bg-primary/90 text-white h-[45px] rounded-15 text-xs font-medium tracking-wider transition-all shadow-sm">
                    Update Status
                </button>
                <button type="button" onclick="closeReviewModal()" class="px-6 bg-white border border-slate-200 text-slate-600 h-[45px] rounded-15 text-xs font-medium tracking-wider transition-all hover:bg-slate-50">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    window.openReviewModal = function (id, status, remarks) {
        document.getElementById('modal-app-id').value = id;
        document.getElementById('modal-status').value = status || 'Pending';
        document.getElementById('modal-remarks').value = remarks;
        document.getElementById('review-modal').classList.remove('hidden');
        document.getElementById('review-modal').classList.add('flex');
    };
    window.closeReviewModal = function () {
        document.getElementById('review-modal').classList.add('hidden');
        document.getElementById('review-modal').classList.remove('flex');
    };
</script>

<?php render_footer(); ?>
