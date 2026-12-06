<?php
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = $_SESSION['staff_id'];

// Handle Uploads
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['document'])) {
    $type = trim($_POST['document_type'] ?? 'Other');
    $file = $_FILES['document'];

    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../../uploads/staff/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0777, true);
        }
        $filename = time() . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $file['name']);
        $targetPath = $uploadDir . $filename;
        $relPath = 'uploads/staff/' . $filename;

        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            $db->query("INSERT INTO staff_documents (staff_id, document_type, document_path) VALUES (:sid, :type, :path)");
            $db->bind(':sid', $staff_id);
            $db->bind(':type', $type);
            $db->bind(':path', $relPath);
            if ($db->execute()) {
                setFlashAndReload("Institutional document deposited successfully into your vault!", "success");
            } else {
                setFlashAndReload("Failed to register document in records.", "error");
            }
        } else {
            setFlashAndReload("Failed to upload the file to server storage.", "error");
        }
    } else {
        setFlashAndReload("Please select a valid document file.", "error");
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    $docId = resolveUuidId($db, 'staff_documents', (string) ($_GET['delete'] ?? ''));
    $db->query("SELECT document_path FROM staff_documents WHERE id = :id AND staff_id = :sid");
    $db->bind(':id', $docId);
    $db->bind(':sid', $staff_id);
    $docToDelete = $db->single();
    if ($docToDelete) {
        $db->query("DELETE FROM staff_documents WHERE id = :id AND staff_id = :sid");
        $db->bind(':id', $docId);
        $db->bind(':sid', $staff_id);
        $db->execute();
        $abs = __DIR__ . '/../../' . $docToDelete->document_path;
        if (file_exists($abs)) {
            @unlink($abs);
        }
        setFlashAndReload("Document removed from vault.", "success", "vault");
    }
}

// Fetch Documents
$db->query("SELECT * FROM staff_documents WHERE staff_id = :id ORDER BY uploaded_at DESC");
$db->bind(':id', $staff_id);
$docs = $db->resultSet();

render_header("Documents Vault");
?>

<!-- Header -->
<?php staff_page_header(
    'HR Documents Vault',
    'Secure repository for employment contracts, educational credentials, and compliance records.',
    '<a href="/staff/profile" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline"><i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Profile</a>'
      . '<button type="button" onclick="document.getElementById(\'uploadModal\').classList.remove(\'hidden\')" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-brand-blue text-white text-xs font-semibold hover:opacity-90"><i class="fas fa-upload text-xs"></i> Deposit Document</button>'
); ?>

<!-- Documents Grid -->
<?php if (empty($docs)): ?>
    <div class="bg-white rounded-2xl border border-[#E6E8EC] p-12 text-center shadow-sm">
        <div class="w-16 h-16 rounded-2xl bg-amber-50 text-brand-gold flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-box-archive w-8 h-8"></i>
        </div>
        <h3 class="font-serif text-lg font-bold text-brand-blue mb-1">Your Vault is Currently Empty</h3>
        <p class="text-xs text-slate-500 max-w-md mx-auto mb-6">
            Upload your CV, degree certificates, teaching license, or appointment letter for school records.
        </p>
        <button onclick="document.getElementById('uploadModal').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-brand-blue text-white rounded-lg text-xs font-bold hover:bg-[#022c61] transition-all">
            <i class="fas fa-plus w-4 h-4 text-brand-gold"></i>
            <span>Upload First Document</span>
        </button>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($docs as $doc): ?>
            <div class="bg-white rounded-2xl border border-[#E6E8EC] p-5 shadow-sm hover:border-brand-gold/60 transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center shrink-0">
                            <i class="fas fa-file-lines w-5 h-5"></i>
                        </div>
                        <span class="text-[11.5px] font-semibold text-slate-400 bg-slate-50 px-2.5 py-1 rounded-md border border-slate-100">
                            <?php echo date('M d, Y', strtotime($doc->uploaded_at)); ?>
                        </span>
                    </div>

                    <h4 class="font-serif text-sm font-bold text-brand-blue mb-1 truncate">
                        <?php echo htmlspecialchars($doc->document_type); ?>
                    </h4>
                    <p class="text-xs text-slate-400 truncate mb-4 font-mono">
                        <?php echo htmlspecialchars(basename($doc->document_path)); ?>
                    </p>
                </div>

                <div class="pt-3 border-t border-[#E6E8EC] flex items-center gap-2">
                    <a href="/<?php echo htmlspecialchars($doc->document_path); ?>" target="_blank"
                       class="flex-1 inline-flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 border border-[#E6E8EC] text-xs font-semibold text-slate-700 transition-colors">
                        <i class="fas fa-arrow-up-right-from-square w-3.5 h-3.5 text-slate-400"></i>
                        <span>View Copy</span>
                    </a>
                    <a href="/staff/profile/vault/delete/<?php echo (int) $doc->id; ?>"
                       onclick="return confirm('Are you sure you want to remove this document from your vault?');"
                       class="p-2 rounded-lg text-rose-500 hover:bg-rose-50 border border-transparent hover:border-rose-100 transition-colors"
                       title="Delete Document">
                        <i class="fas fa-trash w-4 h-4"></i>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Deposit Document Modal -->
<div id="uploadModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm hidden">
    <div class="bg-white w-full max-w-lg rounded-2xl p-6 border border-[#E6E8EC] shadow-sm relative">
        <div class="flex items-center justify-between pb-4 mb-5 border-b border-[#E6E8EC]">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-amber-50 text-brand-gold flex items-center justify-center">
                    <i class="fas fa-cloud-arrow-up w-4 h-4"></i>
                </div>
                <div>
                    <h3 class="font-serif text-base font-bold text-brand-blue">Deposit Document</h3>
                    <p class="text-[11px] text-slate-500">Upload compliance verification records</p>
                </div>
            </div>
            <button onclick="document.getElementById('uploadModal').classList.add('hidden')"
                    class="w-7 h-7 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center">
                <i class="fas fa-xmark w-4 h-4"></i>
            </button>
        </div>

        <form action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Document Classification <span class="text-rose-500">*</span></label>
                <select name="document_type" required class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3.5 py-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white transition-all">
                    <option value="Curriculum Vitae (CV)">Curriculum Vitae (CV)</option>
                    <option value="Degree / Diploma Certificate">Degree / Diploma Certificate</option>
                    <option value="Letter of Appointment">Letter of Appointment</option>
                    <option value="Teaching License / TRCN">Teaching License / TRCN</option>
                    <option value="Birth Certificate / Declaration">Birth Certificate / Declaration</option>
                    <option value="Government Issued ID">Government Issued ID</option>
                    <option value="Other">Other Compliance Document</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5">Select Document File <span class="text-rose-500">*</span></label>
                <input type="file" name="document" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" data-upload="coursework"
                       class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-2.5 text-xs text-slate-700 outline-none focus:border-brand-blue file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-brand-blue file:text-white hover:file:bg-[#022c61]">
                <p class="text-[11px] text-slate-400 mt-1">Accepted: PDF, Word DOCX, PNG, JPG (Max: 10MB)</p>
            </div>

            <div class="pt-4 border-t border-[#E6E8EC] flex items-center justify-end gap-3">
                <button type="button" onclick="document.getElementById('uploadModal').classList.add('hidden')"
                        class="px-4 py-2 border border-[#E6E8EC] rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                    Cancel
                </button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                    <i class="fas fa-check w-4 h-4 text-brand-gold"></i>
                    <span>Deposit File</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php render_footer(); ?>
