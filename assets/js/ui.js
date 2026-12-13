(() => {
    'use strict';

    const storageKey = 'alaraz-theme';
    const root = document.documentElement;

    function readTheme() {
        try {
            return localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
        } catch (error) {
            return 'light';
        }
    }

    function applyTheme(theme, persist = true) {
        const isDark = theme === 'dark';
        root.dataset.theme = isDark ? 'dark' : 'light';

        document.querySelectorAll('.theme-toggle').forEach((toggle) => {
            toggle.setAttribute('aria-checked', String(isDark));
            toggle.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            toggle.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
        });

        if (persist) {
            try {
                localStorage.setItem(storageKey, isDark ? 'dark' : 'light');
            } catch (error) {
                // Theme still works for the current page when storage is unavailable.
            }
        }
    }

    applyTheme(readTheme(), false);

    document.querySelectorAll('.theme-toggle').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark');
        });
        toggle.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                applyTheme(event.key === 'ArrowRight' ? 'dark' : 'light');
            }
        });
    });

    document.querySelectorAll('[data-pull-cord]').forEach((cord) => {
        const handle = cord.querySelector('.pull-cord-handle');
        const line = cord.querySelector('.pull-cord-line');
        const target = cord.dataset.target;
        const baseLength = 42;
        const maxLength = 138;
        const activationY = 98;
        let angle = 0;
        let angularVelocity = 0;
        let length = baseLength;
        let radialVelocity = 0;
        let dragging = false;
        let moved = false;
        let activating = false;
        let lastPointerAngle = 0;
        let lastPointerRadius = baseLength;
        let lastPointerTime = 0;
        let lastFrameTime = 0;
        let frame = 0;

        function render() {
            const x = Math.sin(angle) * length;
            const y = Math.cos(angle) * length;
            line.style.height = `${length}px`;
            line.style.transform = `rotate(${-angle}rad)`;
            handle.style.left = `${x}px`;
            handle.style.top = `${y}px`;
            handle.style.transform = `translate(-50%, -50%) rotate(${angle * 0.12}rad)`;
        }

        function animate(timestamp) {
            if (activating) return;
            const delta = lastFrameTime ? Math.min((timestamp - lastFrameTime) / 1000, 0.04) : 1 / 60;
            lastFrameTime = timestamp;

            if (!dragging) {
                const idleAngle = Math.sin(timestamp / 1550) * 0.11;
                const angularAcceleration = (900 / Math.max(length, baseLength)) * -Math.sin(angle)
                    - 2.25 * angularVelocity
                    + (length <= baseLength + 0.5 ? (idleAngle - angle) * 24 : 0);
                angularVelocity += angularAcceleration * delta;
                angle += angularVelocity * delta;
                angle = Math.max(-1.18, Math.min(1.18, angle));

                const radialAcceleration = (baseLength - length) * 24 - radialVelocity * 8.5;
                radialVelocity += radialAcceleration * delta;
                length += radialVelocity * delta;
                length = Math.max(baseLength, Math.min(maxLength, length));
                if (Math.abs(length - baseLength) < 0.15 && Math.abs(radialVelocity) < 0.15) {
                    length = baseLength;
                    radialVelocity = 0;
                }
            }

            render();
            frame = window.requestAnimationFrame(animate);
        }

        function activate() {
            if (activating || !target) return;
            activating = true;
            window.cancelAnimationFrame(frame);
            dragging = false;
            cord.classList.remove('is-pulling');
            cord.classList.add('is-activating');
            line.style.transition = 'height .32s cubic-bezier(.2,.82,.3,1), transform .32s ease';
            handle.style.transition = 'left .32s ease, top .32s cubic-bezier(.2,.82,.3,1), transform .32s ease';
            angle = 0;
            length = 112;
            render();
            window.setTimeout(() => {
                window.location.href = target;
            }, 380);
        }

        handle.addEventListener('pointerdown', (event) => {
            if (activating) return;
            dragging = true;
            moved = false;
            lastPointerTime = performance.now();
            lastPointerAngle = angle;
            lastPointerRadius = length;
            handle.setPointerCapture(event.pointerId);
            cord.classList.add('is-pulling');
            event.preventDefault();
        });

        handle.addEventListener('pointermove', (event) => {
            if (!dragging || activating) return;
            const rect = cord.getBoundingClientRect();
            const dx = event.clientX - rect.left;
            const dy = event.clientY - rect.top;
            const rawRadius = Math.hypot(dx, dy);
            if (rawRadius > baseLength + 6) moved = true;

            const resistance = Math.max(baseLength, Math.min(maxLength, baseLength + (rawRadius - baseLength) * 0.72));
            const pointerAngle = Math.atan2(dx, Math.max(1, dy));
            const now = performance.now();
            const elapsed = Math.max((now - lastPointerTime) / 1000, 0.001);
            angularVelocity = Math.max(-7, Math.min(7, (pointerAngle - lastPointerAngle) / elapsed));
            radialVelocity = Math.max(-300, Math.min(300, (resistance - lastPointerRadius) / elapsed));
            angle = Math.max(-1.18, Math.min(1.18, pointerAngle));
            length = resistance;
            lastPointerAngle = pointerAngle;
            lastPointerRadius = resistance;
            lastPointerTime = now;
            render();
        });

        handle.addEventListener('pointerup', (event) => {
            if (!dragging) return;
            dragging = false;
            handle.releasePointerCapture(event.pointerId);
            cord.classList.remove('is-pulling');
            const verticalPosition = Math.cos(angle) * length;

            if (!moved) {
                activate();
            } else if (verticalPosition >= activationY) {
                activate();
            }
        });

        handle.addEventListener('pointercancel', () => {
            dragging = false;
            cord.classList.remove('is-pulling');
        });

        handle.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                activate();
            }
        });

        render();
        frame = window.requestAnimationFrame(animate);
    });

    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const heroArt = document.querySelector('.hero-art');
        const heroFrame = heroArt?.querySelector('.image-frame');

        if (heroArt && heroFrame) {
            heroArt.addEventListener('pointermove', (event) => {
                const rect = heroArt.getBoundingClientRect();
                const x = (event.clientX - rect.left) / rect.width - 0.5;
                const y = (event.clientY - rect.top) / rect.height - 0.5;
                heroFrame.style.transform = `translateY(-4px) rotateY(${x * 3.5}deg) rotateX(${-y * 3.5}deg)`;
            });
            heroArt.addEventListener('pointerleave', () => {
                heroFrame.style.transform = 'rotateY(-1deg) rotateX(.5deg)';
            });
        }

        document.querySelectorAll('.project-card').forEach((card) => {
            card.addEventListener('pointermove', (event) => {
                if (event.pointerType === 'touch') return;
                const rect = card.getBoundingClientRect();
                const x = (event.clientX - rect.left) / rect.width - 0.5;
                const y = (event.clientY - rect.top) / rect.height - 0.5;
                card.style.transform = `perspective(900px) rotateY(${x * 2.2}deg) rotateX(${-y * 2.2}deg)`;
            });
            card.addEventListener('pointerleave', () => {
                card.style.transform = '';
            });
        });
    }
})();
