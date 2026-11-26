const cards = [...document.querySelectorAll('.slide')];
const deck = document.querySelector('#deck');
const reader = document.querySelector('#reader');
const previous = document.querySelector('.prev');
const next = document.querySelector('.next');
const play = document.querySelector('#play');
const motion = matchMedia('(prefers-reduced-motion: reduce)');
let paused = motion.matches;
let current = 0;
let expanded = null;
let timer;
let completed = new Set();
const storageKey = 'cap-campus.demarches.v1';
function storageProblem() {
    document.querySelector('#saveinfo').textContent = 'Suivi disponible pour cette visite';
}
try {
    const saved = JSON.parse(localStorage.getItem(storageKey) || '[]');
    if (Array.isArray(saved)) completed = new Set(saved.filter(id => cards.some(card => card.dataset.id === id)));
} catch { storageProblem(); }
function progress() {
    const meter = document.querySelector('#meter');
    meter.max = cards.length;
    meter.value = completed.size;
    document.querySelector('#count').textContent = completed.size + ' / ' + cards.length + ' terminées';
}
function startTimer() {
    clearTimeout(timer);
    if (paused || reader.open || document.hidden || cards.length < 2 || deck.closest('[hidden]')) return;
    timer = setTimeout(() => {
        if (!deck.matches(':hover') && !deck.contains(document.activeElement)) navigate(1);
        else startTimer();
    }, 7000);
}
function draw() {
    const count = cards.length;
    const center = cards[current];
    const left = cards[current - 1];
    const right = cards[current + 1];
    cards.forEach(card => {
        const slot = card === center ? 'center' : card === left ? 'left' : card === right ? 'right' : '';
        card.dataset.slot = slot;
        card.hidden = !slot;
    });
    document.querySelector('.deck-shell').hidden = !count;
    document.querySelector('#position').textContent = count ? (current + 1) + ' / ' + count : '';
    previous.disabled = current === 0;
    next.disabled = current === count - 1;
    play.hidden = count < 2;
    play.textContent = paused ? 'Lancer le défilement' : 'Mettre en pause';
    startTimer();
}
function navigate(direction) {
    if (!cards.length) return;
    current = (current + direction + cards.length) % cards.length;
    draw();
}
cards.forEach(card => {
    const button = card.querySelector('.card-face');
    const box = card.querySelector('.complete-step');
    box.checked = completed.has(card.dataset.id);
    card.classList.toggle('finished', box.checked);
    box.addEventListener('change', () => {
        if (box.checked) completed.add(card.dataset.id);
        else completed.delete(card.dataset.id);
        card.classList.toggle('finished', box.checked);
        try { localStorage.setItem(storageKey, JSON.stringify([...completed])); } catch { storageProblem(); }
        progress();
    });
    button.addEventListener('click', () => {
        expanded = card;
        current = cards.indexOf(card);
        draw();
        clearTimeout(timer);
        document.querySelector('#reader-art').src = card.querySelector('img').src;
        document.querySelector('#reader-title').textContent = button.querySelector('strong').textContent;
        document.querySelector('#reader-stage').textContent = button.querySelector('small').textContent;
        const content = card.querySelector('.card-detail');
        document.querySelector('#reader-content').append(content);
        content.hidden = false;
        reader.showModal();
        reader.scrollTop = 0;
    });
});
reader.querySelector('.reader-close').onclick = () => reader.close();
reader.addEventListener('click', event => { if (event.target === reader) {
    const bounds = reader.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) reader.close();
}});
reader.addEventListener('close', () => {
    const content = reader.querySelector('.card-detail');
    if (!content || !expanded) return;
    content.hidden = true;
    expanded.append(content);
    expanded.querySelector('button').focus();
    expanded = null;
    startTimer();
});
document.querySelectorAll('[data-document]').forEach(box => {
    const key = 'cap-campus.document.' + box.dataset.document;
    try { box.checked = localStorage.getItem(key) === '1'; } catch { storageProblem(); }
    box.onchange = () => {
        try { if (box.checked) localStorage.setItem(key, '1'); else localStorage.removeItem(key); }
        catch { storageProblem(); }
    };
});
previous.onclick = () => navigate(-1);
next.onclick = () => navigate(1);
play.onclick = () => { paused = !paused; draw(); };
motion.addEventListener('change', () => { paused = motion.matches; draw(); });
document.addEventListener('visibilitychange', startTimer);
window.addEventListener('hashchange', () => setTimeout(startTimer, 0));
progress();
draw();
