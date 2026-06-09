/**
 * Global Meme Modal handling
 */

function openModal(src, memeId = null) {
    const modal = document.getElementById('memeModal');
    const modalImg = document.getElementById('modalImg');
    const statsLink = document.getElementById('modalStatsLink');
    const statsBtn = document.getElementById('viewStatsBtn');

    if (!modal || !modalImg) return;

    modal.style.display = "block";
    // Small delay for CSS transition
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);
    modalImg.src = src;

    if (memeId && statsLink && statsBtn) {
        statsBtn.href = `meme_stats.php?id=${memeId}`;
        statsLink.style.display = 'block';
    } else if (statsLink) {
        statsLink.style.display = 'none';
    }
}

function closeModal() {
    const modal = document.getElementById('memeModal');
    if (!modal) return;

    modal.classList.remove('show');
    setTimeout(() => {
        modal.style.display = "none";
    }, 300);
}

// Global initialization
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('memeModal');
    if (modal) {
        // Close on clicking outside the image
        modal.addEventListener('click', function (e) {
            if (e.target === modal || e.target.classList.contains('close-modal')) {
                closeModal();
            }
        });
    }

    // Close on Escape key
    document.addEventListener('keydown', function (event) {
        if (event.key === "Escape") {
            closeModal();
        }
    });
});
