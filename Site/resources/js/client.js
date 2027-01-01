import '../css/client.css';
import { createIcons, Smartphone, Play, Sunrise, Sunset, Moon, ArrowUpRight, ArrowRight,
    ArrowLeft, SlidersHorizontal, Lightbulb, PackageOpen, House, Sofa, BedDouble, ToyBrick,
    CookingPot, DoorOpen, Bath, Footprints, BedSingle, CreditCard, ListChecks, Truck, Wrench } from 'lucide';
import { quote, roomPrice } from './client-quote';

createIcons({ icons: { Smartphone, Play, Sunrise, Sunset, Moon, ArrowUpRight, ArrowRight,
    ArrowLeft, SlidersHorizontal, Lightbulb, PackageOpen, House, Sofa, BedDouble, ToyBrick,
    CookingPot, DoorOpen, Bath, Footprints, BedSingle, CreditCard, ListChecks, Truck, Wrench } });

const find = selector => document.querySelector(selector);
const money = value => new Intl.NumberFormat('ru-RU', { useGrouping: 'always' }).format(value) + ' ₽';
const difference = value => (value > 0 ? '+' : '') + money(value);
const offer = find('#offer');
const summary = () => find('h1').textContent + ' · ' + find('.sum').textContent;

function bindJourney() {
    const steps = [...document.querySelectorAll('#journey [data-step]')];
    const modes = document.querySelectorAll('#journey [data-mode]');
    const prev = find('[data-prev]');
    const next = find('[data-next]');
    let current = 0;
    let mode = 'self';

    function show(index, installation = mode) {
        current = index;
        mode = installation;
        const step = steps[current];
        for (const button of modes) button.setAttribute('aria-pressed', String(button.dataset.mode === mode));
        steps.forEach((button, i) => {
            button.closest('li').classList.toggle('done', i < current);
            if (i === current) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        find('[data-stage]').textContent = (current + 1) + ' из ' + steps.length + ' · ' + step.getAttribute('aria-label');
        find('[data-explanation]').textContent = step.dataset[mode];
        find('[data-devices]').hidden = !offer || mode !== 'self' || step.dataset.step !== 'testing';
        prev.disabled = current === 0;
        next.disabled = current === steps.length - 1;
    }

    steps.forEach((step, index) => step.onclick = () => show(index));
    for (const button of modes) button.onclick = () => show(current, button.dataset.mode);
    prev.onclick = () => show(current - 1);
    next.onclick = () => show(current + 1);
    return visit => {
        show(visit ? 0 : 1, visit ? 'turnkey' : 'self');
        steps[current].focus({ preventScroll: true });
        find('#journey').scrollIntoView();
    };
}

const preview = bindJourney();

document.querySelectorAll('[data-open]').forEach(button => {
    button.onclick = () => document.getElementById(button.dataset.open).showModal();
});
document.querySelectorAll('[data-close]').forEach(button => {
    button.onclick = () => button.closest('dialog').close();
});
window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault();
    const install = find('[data-install]');
    install.hidden = false;
    find('[data-manual]').hidden = true;
    install.onclick = async () => {
        await event.prompt();
        install.hidden = true;
        find('[data-manual]').hidden = false;
        find('#install').close();
    };
});

const story = find('#story');
document.querySelectorAll('[data-story]').forEach(button => {
    button.onclick = () => {
        const { story: id, first, last } = button.dataset;
        find('#story-title').textContent = button.querySelector('.caption').textContent;
        find('[data-socket]').hidden = id !== 'iron';
        find('#story use').setAttribute('href', '#' + id + '-scene');
        const next = find('[data-frame]');
        const show = after => {
            story.classList.toggle('before', !after);
            find('#story p').textContent = after ? last : first;
            next.textContent = after ? 'Посмотреть ещё раз' : 'Что сделает Лапа?';
            next.onclick = () => show(!after);
        };
        show(false);
        story.showModal();
    };
});

const request = find('#request');
const form = request.querySelector('form');
document.querySelectorAll('[data-request]').forEach(button => {
    button.onclick = () => {
        const type = button.dataset.request;
        find('#request-title').textContent = {
            visit: 'Заявка на первый выезд', order: 'Оформление заказа',
            quick: 'Заказ в один клик', call: 'Обратный звонок',
        }[type];
        const visit = type === 'visit';
        find('[data-preview]').hidden = type === 'call';
        find('[data-preview]').onclick = () => {
            request.close();
            preview(visit);
        };
        find('[data-visit]').hidden = !visit;
        find('[data-summary]').hidden = visit;
        if (!visit) find('[data-summary]').textContent = summary() + (type === 'order' ? ' + доставка 500 ₽' : '');
        find('[data-details]').hidden = type !== 'order' && !visit;
        find('[data-address]').textContent = visit ? 'Адрес первого выезда' : 'Адрес доставки';
        find('[data-address] + input').required = type === 'order';
        find('[data-time]').hidden = !visit;
        find('[data-reviewed]').hidden = true;
        form.hidden = false;
        request.showModal();
    };
});
form.onsubmit = event => {
    event.preventDefault();
    form.hidden = true;
    find('[data-reviewed]').hidden = false;
    find('[data-reviewed] button:not([hidden])').focus();
};
request.onclose = () => form.reset();

function bindOffer(saved) {
    const plan = find('.plan');
    const rooms = [...plan.querySelectorAll('button')];
    const active = room => room.getAttribute('aria-pressed') === 'true';
    const bedroom = find('[data-room="bed"]') ? 'bed' : 'living';
    const iron = find('[name=iron]');
    const motion = find('[name=motion]');
    const finish = find('[name=finish]');
    const mirror = find('[data-mirror]');
    const base = Number(offer.dataset.price);
    const originalIntro = find('[data-intro]').textContent;
    const originalLight = find('[data-light]').textContent;
    let previous;

    function update() {
        const selected = rooms.filter(active).map(room => room.dataset.room);
        const count = selected.length;
        find('[data-intro]').textContent = count === rooms.length ? originalIntro : '';
        find('[data-light]').textContent = count === rooms.length ? originalLight : count
            ? 'В отмеченных помещениях — лампа, датчик и беспроводная кнопка. Ночью свет приглушён.'
            : 'Освещение не выбрано.';
        rooms.forEach(room => {
            const info = find('[data-info="' + room.dataset.room + '"]');
            info.classList.toggle('off', !active(room));
        });
        find('[data-entry]').hidden = !selected.includes('hall');
        find('[data-sleep]').hidden = !selected.includes(bedroom) || count !== rooms.length;
        motion.disabled = !selected.includes(bedroom);
        finish.disabled = count === 0;
        if (motion.disabled) motion.checked = false;
        if (finish.disabled) finish.checked = false;
        // В демо показываем пример частично проверенного комплекта с одним хабом.
        const devices = 1 + count * 3 + Number(iron.checked) + Number(motion.checked);
        find('[data-devices]').textContent = 'Подключено устройств: ' + Math.floor(devices * 0.75) + ' из ' + devices + '.';
        const total = quote(base, rooms.length, count, {
            iron: iron.checked, motion: motion.checked, finish: finish.checked,
        });
        find('.sum').textContent = money(total.price);
        find('[data-unit]').textContent = money(roomPrice(base, rooms.length) + (finish.checked ? 300 : 0));
        find('.mobile-total').textContent = money(total.price) + ' · К заказу ↓';
        find('[data-work]').textContent = money(total.work);
        if (previous) {
            find('[data-diff]').textContent = 'Комплект ' + difference(total.price - previous.price)
                + ' · монтаж ' + difference(total.work - previous.work);
        }
        previous = total;
        remember();
    }

    function remember() {
        try {
            sessionStorage.setItem('client-home', JSON.stringify({
                home: offer.dataset.home, summary: summary(), rooms: rooms.filter(active).map(room => room.dataset.room),
                editing: find('[data-edit]').hidden, mirror: plan.classList.contains('mirror'),
                alternate: plan.classList.contains('alternate'),
                iron: iron.checked, motion: motion.checked, finish: finish.checked,
            }));
        } catch {
            // Если браузер запретил хранилище, подбор всё равно работает.
        }
    }

    function edit(enabled) {
        document.querySelectorAll('.editing').forEach(section => section.hidden = !enabled);
        rooms.forEach(room => room.disabled = !enabled);
        find('[data-edit]').hidden = enabled;
        find('.mobile-total').hidden = !enabled;
        if (enabled) plan.scrollIntoView({ block: 'center' });
    }

    rooms.forEach(room => {
        room.onclick = () => {
            room.setAttribute('aria-pressed', String(!active(room)));
            update();
        };
    });
    offer.onchange = update;
    find('[data-edit]').onclick = () => {
        edit(true);
        remember();
    };
    mirror.onclick = () => {
        mirror.setAttribute('aria-pressed', String(plan.classList.toggle('mirror')));
        remember();
    };
    find('[data-layout]').onclick = () => {
        plan.classList.toggle('alternate');
        remember();
    };
    find('[data-reset]').onclick = () => {
        for (const room of rooms) room.setAttribute('aria-pressed', 'true');
        plan.classList.remove('mirror', 'alternate');
        mirror.setAttribute('aria-pressed', 'false');
        iron.checked = motion.checked = finish.checked = false;
        edit(false);
        update();
        offer.scrollIntoView();
    };
    if (location.hash === '#resume' && saved?.home === offer.dataset.home && Array.isArray(saved.rooms)) {
        rooms.forEach(room => room.setAttribute('aria-pressed', String(saved.rooms.includes(room.dataset.room))));
        plan.classList.toggle('mirror', saved.mirror);
        plan.classList.toggle('alternate', saved.alternate);
        mirror.setAttribute('aria-pressed', String(saved.mirror));
        iron.checked = saved.iron;
        motion.checked = saved.motion;
        finish.checked = saved.finish;
        if (saved.editing) edit(true);
    } else if (location.hash === '#customize') {
        edit(true);
    }
    update();
}

function lastChoice() {
    try {
        return JSON.parse(sessionStorage.getItem('client-home'));
    } catch {
        return null;
    }
}

if (offer) {
    bindOffer(lastChoice());
} else {
    const choose = find('#choose');
    const kits = [...choose.querySelectorAll('[data-kit]')];
    function setMode() {
        const custom = choose.querySelector('input:checked').value === 'customize';
        for (const link of kits) link.hash = custom ? 'customize' : '';
    }
    choose.onchange = setMode;
    window.addEventListener('pageshow', () => {
        setMode();
        const saved = lastChoice();
        const kit = kits.find(item => item.pathname === '/komplekt/' + saved?.home);
        const resume = find('[data-resume]');
        resume.hidden = !kit;
        if (!kit) return;
        resume.href = kit.pathname + '#resume';
        resume.querySelector('strong').textContent = saved.summary;
    });
}
