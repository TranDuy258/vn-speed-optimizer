/**
 * VN Speed Optimizer - Smart Access (Trợ lý Tiếp cận)
 * 
 * Auto-fixes common accessibility issues:
 * 1. Viewport Zoom (Fixes user-scalable=no)
 * 2. ARIA Hidden Focus Traps
 * 3. Missing Image Alt Attributes
 * 4. Empty Links
 */

(function () {
    'use strict';

    function vnspoInitAccess() {
        console.log('🦾 VN Speed Optimizer: Smart Access Active');

        // 1. Fix Viewport (Allow Zoom)
        const viewport = document.querySelector('meta[name="viewport"]');
        if (viewport) {
            let content = viewport.getAttribute('content');
            if (content.includes('user-scalable=no') || content.includes('maximum-scale')) {
                // Remove bad attributes
                content = content.replace(/user-scalable=no/g, 'user-scalable=yes');
                content = content.replace(/maximum-scale=\d+(\.\d+)?/g, 'maximum-scale=5.0');
                viewport.setAttribute('content', content);
                console.log('✅ Viewport unlocked for accessibility');
            }
        }

        // 2. Fix ARIA Hidden Focus Traps (Optimized to avoid Layout Thrashing)
        // READ Phase: Identify candidates first
        const hiddenElements = document.querySelectorAll('[aria-hidden="true"]');
        const elementsToFix = [];

        hiddenElements.forEach(el => {
            const focusable = el.querySelectorAll('a, button, input, select, textarea, [tabindex]:not([tabindex="-1"])');
            if (focusable.length > 0) {
                // Check visibility (Triggers Style Recalc, so we do this in the READ phase)
                const style = window.getComputedStyle(el);
                if (style.display !== 'none' && style.visibility !== 'hidden') {
                    elementsToFix.push(el);
                }
            }
        });

        // WRITE Phase: Apply changes in batch
        elementsToFix.forEach(el => {
            el.removeAttribute('aria-hidden');
            console.log('✅ Fixed ARIA Focus Trap:', el);
        });

        // 2.5. Fix Redundant Alt Text (e.g., alt text duplicates link text)
        const imagesWithAlt = document.querySelectorAll('img[alt]');
        let redundantAltFixedCount = 0;
        imagesWithAlt.forEach(img => {
            const alt = img.getAttribute('alt').trim();
            if (alt) { // Only process if alt is not empty
                const parent = img.parentNode;
                if (parent && parent.textContent) {
                    const parentText = parent.textContent.trim();
                    // Check if parent text contains the alt text (case-insensitive)
                    if (parentText.toLowerCase().includes(alt.toLowerCase())) {
                        img.setAttribute('alt', ''); // Mark as decorative
                        img.setAttribute('role', 'presentation');
                        redundantAltFixedCount++;
                        console.log('✅ Fixed Redundant Alt Text:', alt);
                    }
                }
            }
        });
        if (redundantAltFixedCount > 0) {
            console.log(`✅ Fixed ${redundantAltFixedCount} redundant text alternates`);
        }

        // 3. Fix Missing Alt Text
        const images = document.querySelectorAll('img:not([alt])');
        images.forEach(img => {
            // Strategy: Use filename to provide context (SEO Best Practice)
            // preventing the image from being "invisible" to search engines if it has meaning.
            try {
                const url = new URL(img.src);
                const filename = url.pathname.split('/').pop(); // name.jpg
                if (filename) {
                    // Remove extension and separators
                    const cleanName = filename.split('.')[0].replace(/[-_]/g, ' ');

                    // Only use if meaningful (longer than 3 chars, not just numbers)
                    if (cleanName && cleanName.length > 3 && isNaN(cleanName)) {
                        img.setAttribute('alt', cleanName);
                        // console.log('✅ Generated Alt from Filename:', cleanName);
                        return;
                    }
                }
            } catch (e) {
                // Invalid src, ignore
            }

            // Fallback: Mark as presentation if we really can't figure it out
            img.setAttribute('alt', '');
            img.setAttribute('role', 'presentation');
        });
        if (images.length > 0) console.log(`✅ Fixed ${images.length} missing text alternates`);

        // 4. Fix Duplicate Links (Same HREF, Same Text) - Hard to fix via JS automatically without destroying content
        // 5. Fix Heading Order (Skipped Levels)
        // Rule: Heading levels should only increase by one (e.g. h1 -> h3 is bad)
        const headings = document.querySelectorAll('h1, h2, h3, h4, h5, h6');
        let lastLevel = 0;

        headings.forEach(heading => {
            const currentLevel = parseInt(heading.tagName.substring(1));

            // Allow starting at any level (e.g. H2), but subsequent must be <= lastLevel + 1
            if (lastLevel > 0 && currentLevel > lastLevel + 1) {
                const newLevel = lastLevel + 1;
                const newTag = `h${newLevel}`;

                // Create replacement
                const newHeading = document.createElement(newTag);
                newHeading.innerHTML = heading.innerHTML;

                // Copy attributes
                Array.from(heading.attributes).forEach(attr => {
                    newHeading.setAttribute(attr.name, attr.value);
                });

                // Replace
                heading.parentNode.replaceChild(newHeading, heading);
                console.log(`✅ Fixed Heading Order: ${heading.tagName} -> ${newTag}`, newHeading);

                lastLevel = newLevel;
            } else {
                lastLevel = currentLevel;
            }
        });

        // 6. Fix Missing Form Labels (Select, Input, Textarea)
        // Rule: Select element must have an accessible name
        const inputs = document.querySelectorAll('select, textarea, input:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="image"])');
        let fixedLabelsCount = 0;

        inputs.forEach(input => {
            // Check 1: Explicit Label (for="id")
            if (input.id) {
                const label = document.querySelector(`label[for="${input.id}"]`);
                if (label) return;
            }

            // Check 2: Implicit Label (wrapped in label)
            if (input.closest('label')) return;

            // Check 3: ARIA Label
            if (input.hasAttribute('aria-label') || input.hasAttribute('aria-labelledby')) return;

            // Check 4: Title attribute
            if (input.hasAttribute('title')) return; // Fallback, but title is weak.

            // FIX: Apply aria-label
            let newLabel = '';

            // Try Placeholder
            if (input.getAttribute('placeholder')) {
                newLabel = input.getAttribute('placeholder');
            } else {
                // Generic fallback (better than nothing)
                const type = input.tagName.toLowerCase() === 'select' ? 'Selection' : 'Input field';
                newLabel = `${type}`;
            }

            input.setAttribute('aria-label', newLabel);
            fixedLabelsCount++;
        });

        if (fixedLabelsCount > 0) {
            console.log(`✅ Fixed ${fixedLabelsCount} missing form labels`);
        }

        // 6.5 Fix Empty Links (SEO & Accessibility)
        // Rule: Links must have discernible text
        const links = document.querySelectorAll('a[href]');
        let fixedLinksCount = 0;

        links.forEach(link => {
            // Check content
            const hasText = link.textContent.trim().length > 0;
            const hasImg = link.querySelector('img') !== null;
            const hasAria = link.getAttribute('aria-label') || link.getAttribute('aria-labelledby');
            const hasTitle = link.getAttribute('title');

            if (!hasText && !hasImg && !hasAria) {
                // Determine best label
                let newLabel = hasTitle;

                if (!newLabel) {
                    // Fallback: Parse HREF
                    try {
                        const url = new URL(link.href);
                        // Use last segment of path
                        const path = url.pathname.split('/').filter(p => p).pop();
                        if (path) {
                            newLabel = path.replace(/[-_]/g, ' ');
                        } else {
                            newLabel = 'More Info'; // Last resort
                        }
                    } catch (e) {
                        newLabel = 'Link';
                    }
                }

                link.setAttribute('aria-label', newLabel);
                fixedLinksCount++;
            }
        });
        if (fixedLinksCount > 0) console.log(`✅ Fixed ${fixedLinksCount} empty links (added aria-label)`);

        // 7. Fix Invalid List Structure (Direct children of ul/ol must be li)
        // Rule: ul and ol must only directly contain li, script or template elements
        const lists = document.querySelectorAll('ul, ol');
        let fixedListItems = 0;

        lists.forEach(list => {
            // We must convert live collection to array to avoid issues during modification
            Array.from(list.children).forEach(child => {
                const tag = child.tagName.toLowerCase();
                if (tag !== 'li' && tag !== 'script' && tag !== 'template') {
                    // Problem detected: Non-LI child
                    // Fix: Wrap in LI
                    const li = document.createElement('li');

                    // Preserve visual transparency (try not to break layout)
                    li.style.display = 'contents'; // Modern browsers: acts as if li doesn't exist box-wise
                    // Fallback for older browsers or if display:contents behaves weirdly in some contexts:
                    // li.style.listStyle = 'none'; 
                    // li.style.margin = '0';
                    // li.style.padding = '0';

                    // Replace
                    list.replaceChild(li, child);
                    li.appendChild(child);
                    fixedListItems++;
                }
            });
        });
        if (fixedListItems > 0) console.log(`✅ Fixed ${fixedListItems} invalid list items (wrapped in LI)`);
    }

    // Run on Load
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', vnspoInitAccess);
    } else {
        vnspoInitAccess();
    }

})();
