const search = document.querySelector('#pesquisa');
const categories = [...document.querySelectorAll('.categoria')];
const categoryLinks = [...document.querySelectorAll('.catalog-nav a')];
const empty = document.querySelector('#sem-resultados');
const toolbar = document.querySelector('.catalog-tools');
const notice = document.querySelector('[data-catalog-notice]');
const dialog = document.querySelector('.catalog-dialog');
const dialogBody = dialog.querySelector('.catalog-dialog-body');
const dialogTitle = dialog.querySelector('#titulo-produto');
const formatPrice = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();
const searchable = categories.map((element) => ({
    element,
    link: categoryLinks.find((link) => link.hash === '#' + element.id),
    products: [...element.querySelectorAll('.produto')].map((product) => ({
        element: product,
        name: normalize(product.dataset.search),
    })),
}));

function markCategory() {
    const visible = searchable.filter(({element}) => !element.hidden);
    const threshold = toolbar.getBoundingClientRect().bottom + 32;
    const first = visible[0];
    const current = visible.reverse().find(({element}) => element.getBoundingClientRect().top <= threshold) ?? first;
    for (const link of categoryLinks) {
        if (link === current?.link) {
            link.setAttribute('aria-current', 'true');
        } else {
            link.removeAttribute('aria-current');
        }
    }
}

function filterProducts() {
    const words = normalize(search.value).split(/\s+/).filter(Boolean);
    let found = false;
    for (const {element, link, products} of searchable) {
        let hasProducts = false;
        for (const product of products) {
            product.element.hidden = !words.every((word) => product.name.includes(word));
            hasProducts ||= !product.element.hidden;
        }
        element.hidden = !hasProducts;
        if (link) link.hidden = !hasProducts;
        found ||= hasProducts;
    }
    empty.hidden = found;
    markCategory();
}

function measureToolbar() {
    document.body.style.setProperty('--catalog-tools-height', toolbar.offsetHeight + 'px');
    markCategory();
}

search.closest('label').hidden = categories.length === 0;
search.addEventListener('input', filterProducts);
let scrollFrame = 0;
window.addEventListener('scroll', () => {
    if (!scrollFrame) {
        scrollFrame = requestAnimationFrame(() => {
            scrollFrame = 0;
            markCategory();
        });
    }
}, { passive: true });
window.addEventListener('resize', measureToolbar);
window.addEventListener('pageshow', (event) => {
    if (event.persisted) window.location.reload();
});
if (typeof ResizeObserver === 'function') new ResizeObserver(measureToolbar).observe(toolbar);
filterProducts();
measureToolbar();

const cartPanel = document.querySelector('#carrinho-cardapio');
const cartHeading = cartPanel.querySelector('h2');
const cartLines = cartPanel.querySelector('[data-cart-lines]');
const cartNotice = cartPanel.querySelector('[data-cart-notice]');
const removeTemplate = document.querySelector('#catalog-remove-template');
const mobileCart = document.querySelector('.catalog-mobile-cart');
let cartUpdating = false;

function showMobileCart(open, moveFocus) {
    cartPanel.classList.toggle('catalog-cart-expanded', open);
    mobileCart.setAttribute('aria-expanded', String(open));
    if (moveFocus) (open ? cartHeading : mobileCart).focus();
}

mobileCart.setAttribute('role', 'button');
mobileCart.setAttribute('aria-controls', cartPanel.id);
showMobileCart(window.location.hash === '#' + cartPanel.id, false);
mobileCart.addEventListener('click', (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    showMobileCart(mobileCart.getAttribute('aria-expanded') !== 'true', true);
});
mobileCart.addEventListener('keydown', (event) => {
    if (event.key === ' ') {
        event.preventDefault();
        mobileCart.click();
    }
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !dialog.open && mobileCart.offsetWidth
        && mobileCart.getAttribute('aria-expanded') === 'true') {
        showMobileCart(false, true);
    }
});

function updateCart(cart) {
    document.querySelectorAll('[data-cart-count]').forEach((node) => { node.textContent = cart.count; });
    document.querySelectorAll('[data-cart-subtotal]').forEach((node) => {
        node.textContent = formatPrice.format(cart.subtotalCents / 100);
    });
    cartLines.replaceChildren();
    for (const line of cart.lines) {
        const row = document.createElement('li');
        const name = document.createElement('span');
        name.className = 'catalog-line-name';
        name.textContent = line.quantity + ' × ' + line.name;
        const price = document.createElement('strong');
        price.className = 'catalog-line-price';
        price.textContent = formatPrice.format(line.totalCents / 100);
        const remove = removeTemplate.content.firstElementChild.cloneNode(true);
        remove.elements.cart_key.value = line.key;
        remove.elements.line_signature.value = line.signature;
        remove.querySelector('button').setAttribute('aria-label', 'Remover ' + line.name);
        row.append(name, price, remove);
        cartLines.append(row);
    }
    cartLines.hidden = cart.count === 0;
    document.querySelector('[data-cart-empty]').hidden = cart.count > 0;
    mobileCart.classList.toggle('catalog-cart-empty', cart.count === 0);
}

cartLines.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('.catalog-line-remove')) return;

    event.preventDefault();
    if (cartUpdating) return;
    const button = form.querySelector('button');
    const buttons = [...cartLines.querySelectorAll('button')];
    const position = buttons.indexOf(button);
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 18000);
    cartUpdating = true;
    buttons.forEach((control) => { control.disabled = true; });
    cartNotice.textContent = '';
    try {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: request.signal,
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        if (!Array.isArray(data.lines)) throw new Error('Resumo do carrinho indisponível.');
        updateCart(data);
        cartNotice.textContent = data.message;
    } catch (error) {
        cartNotice.textContent = 'Não foi possível confirmar a remoção. Confira o carrinho e tente de novo.';
    } finally {
        window.clearTimeout(timeout);
        cartUpdating = false;
        buttons.forEach((control) => { control.disabled = false; });
        const remaining = cartLines.querySelectorAll('button');
        if (document.activeElement === document.body) {
            (remaining[Math.min(position, remaining.length - 1)] || cartHeading).focus();
        }
    }
});

let noticeTimeout = 0;
function showNotice(message) {
    window.clearTimeout(noticeTimeout);
    notice.classList.add('catalog-notice-live');
    notice.hidden = false;
    notice.textContent = message;
    noticeTimeout = window.setTimeout(() => { notice.hidden = true; }, 5500);
}

const dialogClose = dialog.querySelector('.catalog-close');
function configureForm(form, submitInDialog) {
    const error = form.querySelector('.catalog-error');
    const quantity = form.elements.quantity;
    const groups = [...form.querySelectorAll('fieldset')];
    const adjust = form.querySelectorAll('[data-step]');
    const submit = form.querySelector('.catalog-submit');
    const label = submit.querySelector('span');
    const price = submit.querySelector('output');
    const extras = form.querySelector('[data-paid-extras]');

    function showError(message) {
        error.hidden = false;
        error.textContent = message;
    }

    function applyGroupLimit(group) {
        const message = group.querySelector('[data-limit-message]');
        if (!message) return;
        const options = [...group.querySelectorAll('input[type="checkbox"]')];
        const maximum = Number(group.dataset.max);
        const atLimit = options.filter(option => option.checked).length >= maximum;
        for (const option of options) {
            option.disabled = atLimit && !option.checked;
        }
        const text = atLimit ? 'Limite atingido. Desmarque uma opção para trocar.' : '';
        if (message.textContent !== text) message.textContent = text;
    }

    function render() {
        const count = quantity.valueAsNumber;
        const baseCents = Number(form.dataset.price);
        let extrasCents = 0;
        for (const input of form.querySelectorAll('input[data-cents]:checked:not(:disabled)')) {
            extrasCents += Number(input.dataset.cents);
        }
        price.value = Number.isInteger(count) && count >= 1 && count <= 99
            ? formatPrice.format((baseCents + extrasCents) * count / 100) : '';
        if (extras) {
            const detail = extrasCents > 0 ? 'Adicionais pagos: +' + formatPrice.format(extrasCents / 100) + ' por unidade' : '';
            if (extras.textContent !== detail) extras.textContent = detail;
            extras.hidden = !detail;
        }
        for (const control of adjust) {
            control.disabled = Number(control.dataset.step) < 0 ? count <= 1 : count >= 99;
        }
    }

    for (const control of adjust) {
        control.hidden = false;
        control.addEventListener('click', () => {
            const count = quantity.valueAsNumber || 1;
            quantity.value = Math.min(99, Math.max(1, count + Number(control.dataset.step)));
            render();
        });
    }

    form.addEventListener('input', (event) => {
        const group = event.target.closest('fieldset');
        if (group) applyGroupLimit(group);
        error.hidden = true;
        render();
    });

    form.addEventListener('submit', async (event) => {
        for (const group of groups) {
            const count = group.querySelectorAll('input:checked').length;
            if (count < Number(group.dataset.min) || count > Number(group.dataset.max)) {
                event.preventDefault();
                const title = group.querySelector('legend').firstChild.textContent.trim();
                group.querySelector('legend').after(error);
                showError('Confira a quantidade de opções em ' + title + '.');
                group.querySelector('input').focus();
                return;
            }
        }
        if (!submitInDialog) return;

        event.preventDefault();
        if (submit.disabled || cartUpdating) return;
        const formData = new FormData(form);
        const initial = label.textContent;
        form.querySelector('.catalog-dialog-footer').before(error);
        const request = new AbortController();
        const timeout = window.setTimeout(() => request.abort(), 18000);
        cartUpdating = true;
        submit.disabled = true;
        dialogClose.disabled = true;
        label.textContent = 'Adicionando…';
        error.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: request.signal,
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Resposta inesperada do servidor.');
            }
            const data = await response.json();
            if (!response.ok) {
                showError(data.message || 'Não foi possível adicionar o produto.');
                return;
            }
            if (!Array.isArray(data.lines)) throw new Error('Resumo do carrinho indisponível.');
            updateCart(data);
            showNotice(data.message);
            if (dialog.open && dialogBody.contains(form)) dialog.close();
        } catch {
            showError('Não foi possível confirmar. Confira seu carrinho antes de tentar novamente.');
        } finally {
            window.clearTimeout(timeout);
            cartUpdating = false;
            submit.disabled = false;
            dialogClose.disabled = false;
            label.textContent = initial;
        }
    });
    groups.forEach(applyGroupLimit);
    render();
}

const inlineForm = document.querySelector('.catalog-inline .catalog-product-form');
if (inlineForm) configureForm(inlineForm, false);

if (typeof dialog.showModal === 'function') {
    let trigger = null;
    for (const link of document.querySelectorAll('[data-product]')) {
        link.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button) return;
            const template = document.getElementById('produto-form-' + link.dataset.product);
            if (!template) return;
            event.preventDefault();
            trigger = link;
            dialogTitle.textContent = link.closest('.produto').querySelector('h3').textContent;
            dialogBody.replaceChildren(template.content.cloneNode(true));
            configureForm(dialogBody.querySelector('form'), true);
            dialog.showModal();
            dialogBody.scrollTop = 0;
            document.body.classList.add('catalog-modal-open');
            dialogClose.focus();
        });
    }

    dialogClose.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', (event) => {
        if (dialogClose.disabled) event.preventDefault();
    });
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog || dialogClose.disabled) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        document.body.classList.remove('catalog-modal-open');
        trigger?.focus({ preventScroll: true });
    });
}
