<?php include 'includes/header.php'; ?>

<section class="h-screen flex items-center justify-center pt-20">
    <div class="container mx-auto px-6 text-center">
        <h1 class="text-9xl font-semibold text-white/10 absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 z-0">500</h1>
        <div class="relative z-10">
            <div class="w-24 h-24 bg-orange-500/10 rounded-3xl flex items-center justify-center mx-auto mb-8 animate-pulse">
                <i data-lucide="server-crash" class="text-orange-500 w-12 h-12"></i>
            </div>
            <h2 class="text-4xl font-medium mb-4">Class Dismissed Abruptly</h2>
            <p class="text-slate-400 mb-8 max-w-md mx-auto">Something went wrong on our end. Our technicians are currently fixing the issue.</p>
            <a href="/" class="inline-block bg-primary hover:bg-primary/80 text-white px-8 py-4 rounded-full font-medium transition-all shadow-xl shadow-primary/20">
                Try Again
            </a>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
