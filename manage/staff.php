<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once 'layout.php';

confirmAdminLogin();

$db = new Database();
$db->query("SELECT * FROM staff ORDER BY created_at DESC");
$staffMembers = $db->resultSet();

render_header("Staff Management");
?>

<div class="container mx-auto px-6 py-12">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-semibold text-white mb-1">Staff <span class="text-primary italic">Management</span></h1>
            <p class="text-slate-400 text-sm">Manage teachers, administrators, and support staff.</p>
        </div>
        <div class="flex space-x-3">
            <a href="/manage/staff-add" class="bg-primary hover:bg-primary/80 text-white px-6 py-3 rounded-xl font-medium transition-all shadow-lg shadow-primary/20 flex items-center">
                <i data-lucide="user-plus" class="w-5 h-5 mr-2"></i> Add Staff
            </a>
        </div>
    </div>


    <!-- Staff Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php if(empty($staffMembers)): ?>
            <div class="col-span-full glass p-12 text-center rounded-[2.5rem] border border-white/5">
                <p class="text-slate-500">No staff members found. Add your first teacher above.</p>
            </div>
        <?php else: ?>
            <?php foreach($staffMembers as $member): ?>
            <div class="glass p-8 rounded-[2.5rem] border border-white/5 hover:border-primary/30 transition-all group relative overflow-hidden">
                <div class="absolute top-0 right-0 p-6 opacity-10 group-hover:opacity-20 transition-opacity">
                    <i data-lucide="briefcase" class="w-16 h-16 text-white"></i>
                </div>
                
                <div class="flex items-center space-x-4 mb-6 relative z-10">
                    <div class="w-14 h-14 bg-primary/10 rounded-2xl flex items-center justify-center text-primary border border-white/5">
                        <i data-lucide="user-check" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <h3 class="font-medium text-lg text-white"><?php echo $member->full_name; ?></h3>
                        <p class="text-xs text-slate-500 font-mono tracking-tighter"><?php echo $member->staff_id; ?></p>
                    </div>
                </div>

                <div class="space-y-4 mb-8">
                    <div class="flex items-center text-sm text-slate-400">
                        <i data-lucide="award" class="w-4 h-4 mr-2 text-primary"></i>
                        <span><?php echo $member->designation ?: 'Staff'; ?></span>
                    </div>
                    <div class="flex items-center text-sm text-slate-400">
                        <i data-lucide="mail" class="w-4 h-4 mr-2 text-primary"></i>
                        <span><?php echo $member->email ?: 'No email'; ?></span>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-6 border-t border-white/5">
                    <span class="text-[10px] font-semibold tracking-widest text-green-500 bg-green-500/10 px-3 py-1 rounded-full">
                        <?php echo $member->status; ?>
                    </span>
                    <a href="<?php echo adminManageUrl('staff-view', $member->uuid); ?>" class="text-sm font-medium text-primary hover:underline flex items-center">
                        View Profile <i data-lucide="chevron-right" class="w-4 h-4 ml-1"></i>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php render_footer(); ?>
