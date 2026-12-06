<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

// Mock Notification Hub
function addNotification($user_id, $type, $title, $message, $link = '#') {
    // In a real app, this would save to a 'notifications' table
    // For now, mirroring as an activity log
    logActivity($type, $user_id, "ALERT: $title - $message");
}

// UI Snippet for Notifications List
?>
<div class="glass p-8 rounded-[2.5rem] border border-white/5 space-y-4">
    <div class="flex items-center justify-between mb-2">
        <h3 class="text-[10px] font-semibold text-slate-500 tracking-widest">Recent Notifications</h3>
        <span class="w-2 h-2 bg-indigo-500 rounded-full animate-pulse"></span>
    </div>
    
    <div class="space-y-3">
        <div class="p-4 bg-white/5 rounded-2xl border border-white/5 hover:bg-white/10 transition-all cursor-pointer group">
            <div class="flex items-center space-x-3 mb-1">
                <i data-lucide="bell" class="w-3 h-3 text-indigo-400"></i>
                <p class="text-[10px] font-semibold text-indigo-400">New Material</p>
            </div>
            <p class="text-xs font-medium text-white mb-1">Intro to Quantum Physics Notes</p>
            <p class="text-[9px] text-slate-500 italic">Added 2 hours ago by Dr. Sarah</p>
        </div>

        <div class="p-4 bg-white/5 rounded-2xl border border-white/5 hover:bg-white/10 transition-all cursor-pointer group">
            <div class="flex items-center space-x-3 mb-1">
                <i data-lucide="check-square" class="w-3 h-3 text-green-400"></i>
                <p class="text-[10px] font-semibold text-green-400">Assignment Graded</p>
            </div>
            <p class="text-xs font-medium text-white mb-1">Math Quiz: Statistics</p>
            <p class="text-[9px] text-slate-500 italic">Score: 9/10 • Graded 5 hours ago</p>
        </div>

        <div class="p-4 bg-white/5 rounded-2xl border border-red-500/10 hover:bg-white/10 transition-all cursor-pointer group">
            <div class="flex items-center space-x-3 mb-1">
                <i data-lucide="clock-4" class="w-3 h-3 text-red-500"></i>
                <p class="text-[10px] font-semibold text-red-500">Deadline Near</p>
            </div>
            <p class="text-xs font-medium text-white mb-1">English Literature Essay</p>
            <p class="text-[9px] text-slate-500 italic">Due in 12 hours! Pulse your submission now.</p>
        </div>
    </div>
</div>
