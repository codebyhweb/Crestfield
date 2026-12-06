<?php 
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once 'layout.php';

confirmAdminLogin();

$db = new Database();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_staff'])) {
    // 1. Generate Staff ID (e.g., STF/2026/001)
    $db->query("SELECT MAX(id) as last_id FROM staff");
    $lastId = $db->single()->last_id ?? 0;
    $nextId = str_pad($lastId + 1, 3, '0', STR_PAD_LEFT);
    $staffId = "STF/" . date('Y') . "/" . $nextId;
    
    // 2. Collect Data
    $fullName = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'] ?: 'staff123', PASSWORD_DEFAULT);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $designation = trim($_POST['designation']);
    $department = trim($_POST['department']);
    $uuid = bin2hex(random_bytes(18));
    
    try {
        $db->query("INSERT INTO staff (uuid, staff_id, username, password, full_name, email, phone, designation, department) 
                    VALUES (:uuid, :stid, :user, :pass, :name, :email, :phone, :desig, :dept)");
        $db->bind(':uuid', $uuid);
        $db->bind(':stid', $staffId);
        $db->bind(':user', $username);
        $db->bind(':pass', $password);
        $db->bind(':name', $fullName);
        $db->bind(':email', $email);
        $db->bind(':phone', $phone);
        $db->bind(':desig', $designation);
        $db->bind(':dept', $department);
        
        $db->execute();
        
        logActivity('admin', $_SESSION['admin_id'], "Added staff member: $fullName ($staffId)");
        redirect('/manage/staff', "Staff $fullName has been added successfully.");
        
    } catch (PDOException $e) {
        setFlashAndReload("Error: Username or Email already exists.", "error", "/manage/staff-add");
    }
}

render_header("Add Staff Member");
?>

<div class="container mx-auto px-6 py-12">
    <div class="max-w-3xl mx-auto">
        <div class="flex items-center space-x-4 mb-8">
            <a href="/manage/staff" class="p-3 bg-white/5 rounded-2xl hover:bg-white/10 transition-all text-slate-400">
                <i data-lucide="chevron-left" class="w-6 h-6"></i>
            </a>
            <div>
                <h1 class="text-3xl font-semibold text-white">Add <span class="text-primary italic">Staff</span></h1>
                <p class="text-slate-400 text-sm">Create a new teacher or administrative staff account.</p>
            </div>
        </div>


        <form action="" method="POST" class="space-y-6">
            <div class="glass p-8 rounded-[2.5rem] border border-white/5 space-y-6">
                <!-- Profile -->
                <div class="space-y-4">
                    <h3 class="text-sm font-medium text-slate-500 tracking-widest">Personal Info</h3>
                    <div class="space-y-2">
                        <label class="text-xs text-slate-400 font-medium ">Full Name</label>
                        <input type="text" name="full_name" required placeholder="Full Name" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Email Address</label>
                            <input type="email" name="email" required placeholder="email@OGWNPS.com" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Phone Number</label>
                            <input type="tel" name="phone" placeholder="+234..." class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                    </div>
                </div>

                <hr class="border-white/5">

                <!-- Designation -->
                <div class="space-y-4">
                    <h3 class="text-sm font-medium text-slate-500 tracking-widest">Job Details</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Designation</label>
                            <input type="text" name="designation" placeholder="e.g. Senior Teacher" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Department</label>
                            <input type="text" name="department" placeholder="e.g. Science" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                    </div>
                </div>

                <hr class="border-white/5">

                <!-- Auth -->
                <div class="space-y-4">
                    <h3 class="text-sm font-medium text-slate-500 tracking-widest">Login Credentials</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Portal Username</label>
                            <input type="text" name="username" required placeholder="User unique ID" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs text-slate-400 font-medium ">Initial Password</label>
                            <input type="password" name="password" placeholder="Defaults to staff123" class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white focus:border-primary/50 outline-none transition-all h-[45px]">
                        </div>
                    </div>
                </div>

                <div class="pt-6">
                    <button type="submit" name="add_staff" class="w-full bg-primary hover:bg-primary/80 text-white font-semibold h-[45px] rounded-2xl shadow-xl shadow-primary/20 transition-all tracking-widest">
                        Save Staff Record
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php render_footer(); ?>
