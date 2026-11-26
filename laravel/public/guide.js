const motion = matchMedia('(prefers-reduced-motion: reduce)');
const dateFormat = new Intl.DateTimeFormat('fr-FR', {timeZone: 'UTC'});

function formatDate(date) {
    return date ? dateFormat.format(new Date(date + 'T00:00:00Z')) : 'Indéterminée';
}

function watchCarousel(region, move, canAdvance, delay) {
    let timer;
    const canRotate = () => canAdvance() && !motion.matches && !document.hidden
        && !region.matches(':hover') && !region.contains(document.activeElement);

    function schedule() {
        clearTimeout(timer);
        if (canRotate()) {
            timer = setTimeout(() => {
                if (canRotate()) move(1);
            }, delay);
        }
    }

    region.addEventListener('pointerenter', schedule);
    region.addEventListener('pointerleave', schedule);
    region.addEventListener('focusin', schedule);
    region.addEventListener('focusout', () => setTimeout(schedule, 0));
    region.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || event.target.closest('select, input') || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        move(event.key === 'ArrowLeft' ? -1 : 1, true);
    });
    motion.addEventListener('change', schedule);
    document.addEventListener('visibilitychange', schedule);
    return schedule;
}

function initGuide(guide) {
    const deckShell = guide.querySelector('.deck-shell');
    const deck = guide.querySelector('#deck');
    const cards = [...deck.querySelectorAll('.slide')];
    const previous = deckShell.querySelector('.prev');
    const next = deckShell.querySelector('.next');
    const reader = document.querySelector('#reader');
    let current = 0;
    let expanded;
    let opener;
    const schedule = watchCarousel(deckShell, navigate, () => cards.length > 1 && !reader.open, 7000);

    function draw() {
        const count = cards.length;
        const center = cards[current];
        const left = count > 2 ? cards[(current - 1 + count) % count] : null;
        const right = count > 1 ? cards[(current + 1) % count] : null;
        const focusInCards = deck.contains(document.activeElement);
        for (const card of cards) {
            const slot = card === center ? 'center' : card === left ? 'left' : card === right ? 'right' : '';
            card.dataset.slot = slot;
            card.hidden = !slot;
        }
        deckShell.hidden = !count;
        previous.disabled = count < 2;
        next.disabled = count < 2;
        if (focusInCards) center?.querySelector('.card-face').focus({preventScroll: true});
        schedule();
    }

    function navigate(direction) {
        if (cards.length < 2) return;
        current = (current + direction + cards.length) % cards.length;
        draw();
    }

    for (const [index, card] of cards.entries()) {
        const button = card.querySelector('.card-face');
        const content = card.querySelector('.card-detail');
        const date = content.querySelector('.deadline-line');
        if (date) date.textContent = 'Date limite · ' + formatDate(card.dataset.deadline);
        button.addEventListener('click', () => {
            current = index;
            draw();
            expanded = card;
            opener = button;
            reader.querySelector('#reader-art').src = button.querySelector('img').src;
            reader.querySelector('#reader-title').textContent = button.querySelector('strong').textContent;
            reader.querySelector('#reader-stage').textContent = button.querySelector('small').textContent;
            reader.querySelector('#reader-content').append(content);
            content.hidden = false;
            reader.showModal();
            reader.scrollTop = 0;
            schedule();
        });
    }
    reader.querySelector('.reader-close').addEventListener('click', () => reader.close());
    reader.addEventListener('click', event => {
        if (event.target !== reader) return;
        const bounds = reader.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom) reader.close();
    });
    reader.addEventListener('close', () => {
        const content = reader.querySelector('.card-detail');
        if (!content || !expanded) return;
        content.hidden = true;
        expanded.append(content);
        opener.focus({preventScroll: true});
        expanded = null;
        opener = null;
        schedule();
    });

    previous.addEventListener('click', () => navigate(-1));
    next.addEventListener('click', () => navigate(1));
    const redirectLegacyTracking = () => {
        if (location.hash === '#suivi') location.replace(guide.dataset.trackingUrl || '/suivi');
    };
    window.addEventListener('hashchange', redirectLegacyTracking);
    redirectLegacyTracking();
    draw();
}

function initTracking(tracking) {
    const carousel = tracking.querySelector('#step-carousel');
    const previous = carousel.querySelector('.step-prev');
    const next = carousel.querySelector('.step-next');
    const empty = carousel.querySelector('#steps-empty');
    const announcement = carousel.querySelector('#step-announcement');
    const saveinfo = tracking.querySelector('#saveinfo');
    const saveError = carousel.querySelector('#step-save-error');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const wheel = tracking.querySelector('.task-wheel');
    const wheelLabel = wheel.querySelector('#wheel-label');
    const wheelSegments = new Map([...wheel.querySelectorAll('.wheel-segment')].map(segment => [segment.dataset.step, segment]));
    const entries = [...carousel.querySelectorAll('.suivi-row')].map(row => ({
        id: row.dataset.step,
        row,
        select: row.querySelector('.step-status'),
        date: row.querySelector('.step-deadline'),
        title: row.querySelector('h3').textContent,
        deadline: row.dataset.deadline,
        status: row.querySelector('.step-status').value,
    }));
    let pending = [];
    let ordered = [];
    let current;
    let saving = 0;
    let saveQueue = Promise.resolve();
    const schedule = watchCarousel(carousel, navigate, () => pending.length > 1 && !saving, 10000);

    function drawCarousel(announce = false) {
        for (const entry of entries) entry.row.hidden = entry !== current;
        empty.hidden = Boolean(current);
        const hasAnotherCard = ordered.length > (current ? 1 : 0);
        previous.disabled = !hasAnotherCard;
        next.disabled = !hasAnotherCard;
        if (announce && current) announcement.textContent = current.title;
        schedule();
    }

    function navigate(direction, userInitiated = false) {
        const available = userInitiated ? ordered : pending;
        if (!available.length) return;
        const focusInCard = current?.row.contains(document.activeElement);
        const index = available.indexOf(current);
        const fallback = direction > 0 ? 0 : available.length - 1;
        current = available[index < 0 ? fallback : (index + direction + available.length) % available.length];
        drawCarousel(userInitiated);
        if (focusInCard) carousel.focus({preventScroll: true});
    }

    function updateProgress(returnToPending = false) {
        const relevant = entries.filter(entry => entry.status !== 'not-applicable');
        pending = relevant.filter(entry => entry.status !== 'done').sort((left, right) =>
            Number(left.status === 'waiting') - Number(right.status === 'waiting')
            || (left.deadline || '9999-12-31').localeCompare(right.deadline || '9999-12-31')
            || Number(right.status === 'in-progress') - Number(left.status === 'in-progress')
        );
        ordered = pending.concat(entries.filter(entry => entry.status === 'done' || entry.status === 'not-applicable'));
        if (!current || returnToPending) current = pending[0] || null;
        const completed = relevant.length - pending.length;
        const total = entries.length;
        const percent = total ? Math.round(100 * completed / total) : 0;
        const span = total ? 100 / total : 0;
        const dash = span - Math.min(1.15, span * .18);
        for (const [index, entry] of entries.entries()) {
            const segment = wheelSegments.get(entry.id);
            entry.date.textContent = formatDate(entry.deadline);
            segment.classList.toggle('is-complete', entry.status === 'done');
            segment.setAttribute('stroke-dasharray', `${dash} 100`);
            segment.setAttribute('stroke-dashoffset', String(-span * index));
        }
        wheel.setAttribute('aria-valuenow', percent);
        wheel.setAttribute('aria-valuetext', `${completed} démarches sur ${total} terminées`);
        wheelLabel.textContent = percent + ' %';
        empty.textContent = relevant.length
            ? 'Toutes tes démarches sont terminées.' : 'Aucune démarche à réaliser pour le moment.';
        drawCarousel();
    }

    async function save(url, fields) {
        const headers = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken};
        if ('status' in fields) headers.Prefer = 'return=representation';
        let message = 'Impossible d’enregistrer cette modification. Réessaie.';
        saveError.hidden = true;
        try {
            const response = await fetch(url, {method: 'PUT', headers, body: JSON.stringify(fields)});
            if (response.status === 204) return {};
            if (response.status === 200 && response.headers.get('Preference-Applied') === 'return=representation') {
                return await response.json();
            }
            if (response.status === 401 || response.status === 419) {
                message = 'Ta session a expiré. Recharge la page ou reconnecte-toi pour enregistrer la modification.';
            }
        } catch { /* L’état confirmé reste affiché si le serveur est indisponible. */ }
        saveError.textContent = message;
        saveError.hidden = false;
        return null;
    }

    function queueSave(control, url, fields, applyResult) {
        const hadFocus = document.activeElement === control;
        control.disabled = true;
        saving++;
        schedule();
        saveQueue = saveQueue.then(async () => {
            try {
                const result = await save(url, fields);
                applyResult(result);
                if (result) saveinfo.textContent = 'Modification enregistrée.';
            } finally {
                control.disabled = false;
                saving--;
                if (hadFocus && document.activeElement === document.body) {
                    (control.getClientRects().length ? control : carousel).focus({preventScroll: true});
                }
                schedule();
            }
        });
    }

    for (const entry of entries) {
        entry.select.addEventListener('change', () => {
            const status = entry.select.value;
            const wasPending = pending.includes(entry);
            queueSave(entry.select, entry.row.dataset.saveUrl, {status}, result => {
                if (result) {
                    entry.status = status;
                    if (result.deadlines) {
                        for (const item of entries) item.deadline = result.deadlines[item.id] || '';
                    }
                }
                entry.select.value = entry.status;
                updateProgress(result && current === entry && wasPending && (status === 'done' || status === 'not-applicable'));
            });
        });
    }
    for (const box of carousel.querySelectorAll('[data-document]')) {
        box.addEventListener('change', () => {
            const checked = box.checked;
            queueSave(box, box.dataset.saveUrl, {checked}, result => {
                if (!result) box.checked = !checked;
            });
        });
    }
    previous.addEventListener('click', () => navigate(-1, true));
    next.addEventListener('click', () => navigate(1, true));
    updateProgress();
}

const guide = document.querySelector('#guide');
const tracking = document.querySelector('#suivi');
if (guide) initGuide(guide);
if (tracking) initTracking(tracking);
