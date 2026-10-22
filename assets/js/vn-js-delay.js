(function () {
    const userInteractionEvents = ["mouseover", "keydown", "touchmove", "touchstart", "wheel"];
    let delayedScripts = [];
    let isInteracted = false;

    function runScripts() {
        if (isInteracted) return;
        isInteracted = true;

        // Collect all delayed scripts
        document.querySelectorAll('script[type="vnspo/delayed"]').forEach(function (script) {

            let newScript = document.createElement("script");

            // Copy attributes
            Array.from(script.attributes).forEach(attr => {
                if (attr.name !== "type" && attr.name !== "data-vnspo-src") {
                    newScript.setAttribute(attr.name, attr.value);
                }
            });

            // Restore src
            if (script.getAttribute("data-vnspo-src")) {
                newScript.setAttribute("src", script.getAttribute("data-vnspo-src"));
            }

            // Restore content
            if (script.innerHTML) {
                newScript.innerHTML = script.innerHTML;
            }

            // Replace
            script.parentNode.replaceChild(newScript, script);
        });

        // Remove event listeners
        userInteractionEvents.forEach(event => window.removeEventListener(event, runScripts, { passive: true }));
    }

    // Add event listeners
    userInteractionEvents.forEach(event => window.addEventListener(event, runScripts, { passive: true }));
})();
