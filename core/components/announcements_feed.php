<?php 

/**
 * Renders a targeted announcement feed
 */
function render_announcement_feed($userId, $userType = 'Staff') {
    $db = new Database();
    
    // Logic: Fetch general + userType specific + (if Teacher/Student, class specific)
    $query = "SELECT * FROM announcements 
              WHERE (audience = 'General' OR audience = :ut OR audience = 'Everyone')
              AND status = 'Published'
              ORDER BY created_at DESC LIMIT 5";
              
    $db->query($query);
    $db->bind(':ut', $userType);
    $announcements = $db->resultSet();
    ?>
    
    <div class="glass p-10 rounded-[3.5rem] border border-white/5 space-y-8">
        <div class="flex justify-between items-center">
            <h3 class="text-xl font-semibold text-white italic tracking-tighter">Campus <span class="text-pink-500 NOT-italic">Notices</span></h3>
            <span class="p-2 bg-white/5 rounded-xl border border-white/5 text-[9px] font-semibold text-slate-500 tracking-widest"><?php echo count($announcements); ?> New</span>
        </div>

        <div class="space-y-6">
            <?php if(empty($announcements)): ?>
                <p class="text-[10px] text-slate-500 italic text-center py-4">No active broadcasts at this time.</p>
            <?php endif; ?>

            <?php foreach($announcements as $a): 
                $priorityColor = ($a->priority == 'High' || $a->priority == 'Urgent') ? 'red' : 'indigo';
            ?>
            <div class="group cursor-pointer">
                <div class="flex items-center space-x-3 mb-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-<?php echo $priorityColor; ?>-500 shadow-lg shadow-<?php echo $priorityColor; ?>-500/50"></span>
                    <span class="text-[9px] font-semibold text-slate-500 tracking-widest"><?php echo date('M d, Y', strtotime($a->created_at)); ?></span>
                </div>
                <h5 class="text-sm font-semibold text-white italic group-hover:text-pink-500 transition-colors"><?php echo $a->title; ?></h5>
                <p class="text-[10px] text-slate-500 mt-2 line-clamp-2 leading-relaxed"><?php echo strip_tags($a->message); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        
        <a href="#" class="block text-center text-[9px] font-semibold text-slate-600 hover:text-white tracking-[0.3em] pt-4 border-t border-white/5 transition-all">View Official Bulletin</a>
    </div>

    <?php
}
?>
