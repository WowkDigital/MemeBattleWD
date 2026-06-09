/* Mobile Menu Logic */
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('mobile-menu-toggle');
    const nav = document.getElementById('main-nav');

    if (toggleBtn && nav) {
        // Show button on mobile via JS checking or CSS media query (handled in CSS)
        // Actually best to handle display in CSS
        
        toggleBtn.addEventListener('click', () => {
            nav.classList.toggle('active');
        });
    }
});
