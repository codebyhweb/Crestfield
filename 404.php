<?php include 'includes/header.php'; ?>

<section class="h-screen flex items-center justify-center pt-20">
    <div class="container mx-auto px-6 text-center">
        <h1 class="text-9xl font-semibold text-white/10 absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 z-0">404</h1>
        <div class="relative z-10">
            <div class="w-24 h-24 bg-red-500/10 rounded-3xl flex items-center justify-center mx-auto mb-8 animate-bounce">
                <i data-lucide="search-x" class="text-red-500 w-12 h-12"></i>
            </div>
            <h2 class="text-4xl font-medium mb-4">Lost in the Hallways?</h2>
            <p class="text-slate-400 mb-8 max-w-md mx-auto">The page you're looking for was moved or doesn't exist. Let's get you back to class.</p>
            <a href="/" class="inline-block bg-primary hover:bg-primary/80 text-white px-8 py-4 rounded-full font-medium transition-all shadow-xl shadow-primary/20">
                Back to Campus
            </a>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
