(function (window) {
    'use strict';

    window.initHireSwipeDeck = function (config) {
        const deckEl = document.getElementById(config.deckId);
        const acceptBtn = document.getElementById(config.acceptBtnId);
        const rejectBtn = document.getElementById(config.rejectBtnId);
        const infoBtn = document.getElementById(config.infoBtnId);
        const controlsWrap = document.getElementById(config.controlsId);
        const emptyStateEl = document.getElementById(config.emptyStateId);
        const counterBadge = document.getElementById(config.counterBadgeId);

        let cards = Array.from(deckEl.querySelectorAll('.hs-swipe-card'));
        let isBusy = false;

        function updateStackVisuals() {
            cards = Array.from(deckEl.querySelectorAll('.hs-swipe-card'));

            if (counterBadge) {
                counterBadge.textContent = `${cards.length} remaining`;
            }

            if (cards.length === 0) {
                deckEl.classList.add('d-none');
                if (controlsWrap) controlsWrap.classList.add('d-none');
                if (emptyStateEl) emptyStateEl.classList.remove('d-none');
                return;
            }

            cards.forEach((card, index) => {
                card.classList.remove('is-active', 'is-next');
                card.style.display = index > 1 ? 'none' : 'flex';
                if (index === 0) {
                    card.classList.add('is-active');
                    attachDragHandlers(card);
                } else if (index === 1) {
                    card.classList.add('is-next');
                }
            });
        }

        function setControlsDisabled(disabled) {
            if (acceptBtn) acceptBtn.disabled = disabled;
            if (rejectBtn) rejectBtn.disabled = disabled;
            if (infoBtn) infoBtn.disabled = disabled;
        }

        async function commitSwipe(card, action) {
            if (isBusy || !card) return;

            const extraPayload = typeof config.getExtraPayload === 'function' ? config.getExtraPayload(card) : {};
            if (extraPayload === false) {
                card.style.transform = '';
                resetStamps(card);
                return;
            }

            isBusy = true;
            setControlsDisabled(true);

            // Animate card out immediately for responsive feel
            card.classList.remove('dragging');
            card.classList.add(action === 'accept' ? 'fly-right' : 'fly-left');

            const body = new URLSearchParams({
                csrf_token: config.csrfToken,
                action: action,
                target_id: card.dataset.id,
                ...extraPayload
            });

            try {
                const response = await fetch(config.endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: body.toString()
                });

                const data = await response.json();

                if (!response.ok || !data.success) {
                    // Revert card on server failure
                    card.classList.remove('fly-right', 'fly-left');
                    card.style.transform = '';
                    resetStamps(card);
                    showToast(data.message || 'Action could not be saved. Please try again.', 'danger');
                } else {
                    setTimeout(() => {
                        card.remove();
                        updateStackVisuals();
                    }, 250);

                    if (data.matched && typeof config.onMatch === 'function') {
                        config.onMatch(data);
                    } else if (data.message) {
                        showToast(data.message, action === 'accept' ? 'success' : 'secondary');
                    }
                }
            } catch (err) {
                card.classList.remove('fly-right', 'fly-left');
                card.style.transform = '';
                resetStamps(card);
                showToast('Network error while saving swipe. Please retry.', 'danger');
            } finally {
                setTimeout(() => {
                    isBusy = false;
                    setControlsDisabled(false);
                }, 260);
            }
        }

        function resetStamps(card) {
            const acc = card.querySelector('.hs-stamp-accept');
            const rej = card.querySelector('.hs-stamp-reject');
            if (acc) acc.style.opacity = '0';
            if (rej) rej.style.opacity = '0';
        }

        function attachDragHandlers(card) {
            if (card.dataset.dragBound === '1') return;
            card.dataset.dragBound = '1';

            let startX = 0;
            let currentX = 0;
            let dragging = false;

            const stampAccept = card.querySelector('.hs-stamp-accept');
            const stampReject = card.querySelector('.hs-stamp-reject');

            card.addEventListener('pointerdown', (e) => {
                if (isBusy || e.target.closest('button, a')) return;
                dragging = true;
                startX = e.clientX;
                currentX = 0;
                card.classList.add('dragging');
                card.setPointerCapture(e.pointerId);
            });

            card.addEventListener('pointermove', (e) => {
                if (!dragging) return;
                currentX = e.clientX - startX;
                const rotate = currentX * 0.055;
                card.style.transform = `translateX(${currentX}px) rotate(${rotate}deg)`;

                const intensity = Math.min(Math.abs(currentX) / 100, 1);
                if (currentX > 0) {
                    if (stampAccept) stampAccept.style.opacity = String(intensity);
                    if (stampReject) stampReject.style.opacity = '0';
                } else {
                    if (stampReject) stampReject.style.opacity = String(intensity);
                    if (stampAccept) stampAccept.style.opacity = '0';
                }
            });

            function endDrag() {
                if (!dragging) return;
                dragging = false;
                card.classList.remove('dragging');

                const threshold = 105;
                if (currentX >= threshold) {
                    commitSwipe(card, 'accept');
                } else if (currentX <= -threshold) {
                    commitSwipe(card, 'reject');
                } else {
                    card.style.transform = '';
                    resetStamps(card);
                }
            }

            card.addEventListener('pointerup', endDrag);
            card.addEventListener('pointercancel', endDrag);
        }

        if (acceptBtn) {
            acceptBtn.addEventListener('click', () => {
                const topCard = deckEl.querySelector('.hs-swipe-card.is-active');
                commitSwipe(topCard, 'accept');
            });
        }

        if (rejectBtn) {
            rejectBtn.addEventListener('click', () => {
                const topCard = deckEl.querySelector('.hs-swipe-card.is-active');
                commitSwipe(topCard, 'reject');
            });
        }

        if (infoBtn && typeof config.onInspect === 'function') {
            infoBtn.addEventListener('click', () => {
                const topCard = deckEl.querySelector('.hs-swipe-card.is-active');
                if (topCard) config.onInspect(topCard);
            });
        }

        function showToast(message, variant) {
            const toastArea = document.getElementById('hsToastArea');
            if (!toastArea) return;
            const toast = document.createElement('div');
            toast.className = `alert alert-${variant} shadow-sm rounded-3 py-2 px-3 small mb-2`;
            toast.textContent = message;
            toastArea.appendChild(toast);
            setTimeout(() => toast.remove(), 2600);
        }

        updateStackVisuals();
    };
})(window);