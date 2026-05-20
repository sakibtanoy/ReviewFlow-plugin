/**
 * ReviewFlow Google Reviews - Frontend Interactivity
 */

(function() {
    'use strict';

    // Global toggle function for Read More/Less
    window.toggleReadMore = function(event) {
        const button = event.target;
        const textElement = button.previousElementSibling;

        if (!textElement) return;

        if (textElement.classList.contains('collapsed')) {
            textElement.classList.remove('collapsed');
            textElement.classList.add('expanded');
            button.textContent = 'Show less';
        } else {
            textElement.classList.remove('expanded');
            textElement.classList.add('collapsed');
            button.textContent = 'Show more';
        }
    };

    // Initialize layout templates on document load
    document.addEventListener("DOMContentLoaded", function() {
        // 1. Scan all reviews and check if text content overflows the 3-line limit (works on all layouts)
        const wrappers = document.querySelectorAll('.review-text-wrapper');
        wrappers.forEach(function(wrapper) {
            const textElement = wrapper.querySelector('.review-text');
            const btn = wrapper.querySelector('.read-more-btn');
            
            if (textElement && btn) {
                // If the actual scroll height exceeds visible client height (clamped by webkit-line-clamp), show button
                if (textElement.scrollHeight > textElement.clientHeight) {
                    btn.style.display = 'inline-block';
                }
            }
        });

        // 2. Duplicate reviews inside each marquee row to create a seamless infinite marquee loop
        const row1 = document.getElementById('sayyes-row-1');
        const row2 = document.getElementById('sayyes-row-2');

        if (row1 && row1.children.length > 0) {
            row1.innerHTML += row1.innerHTML;
        }

        if (row2 && row2.children.length > 0) {
            row2.innerHTML += row2.innerHTML;
        }
    });
})();
