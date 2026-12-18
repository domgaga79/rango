'use strict';

const checkout = document.getElementById('checkout');
const neighborhood = document.getElementById('bairro');
const address = document.getElementById('endereco-entrega');
const pickupLocation = document.getElementById('local-retirada');
const costTitle = document.getElementById('custo-titulo');
const payment = document.getElementById('pagamento');
const changeField = document.getElementById('campo-troco');
const changeInput = document.getElementById('troco');
const delivery = document.getElementById('entrega');
const total = document.getElementById('total');
const deliveryMinimum = document.getElementById('minimo-entrega');
const subtotalCents = Number(checkout.dataset.subtotalCents);
const currency = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

function showTotal() {
    const pickup = checkout.elements.recebimento.value === 'retirada';
    const fee = pickup ? '0' : neighborhood.selectedOptions[0]?.dataset.feeCents;
    costTitle.textContent = pickup ? 'Retirada' : 'Frete';
    delivery.textContent = pickup ? 'Grátis' : (fee === undefined ? 'A calcular' : currency.format(Number(fee) / 100));
    total.textContent = fee === undefined ? 'Selecione o bairro' : currency.format((subtotalCents + Number(fee)) / 100);
}

function showFulfillment() {
    const pickup = checkout.elements.recebimento.value === 'retirada';
    address.hidden = pickup;
    pickupLocation.hidden = !pickup;
    if (deliveryMinimum) {
        deliveryMinimum.hidden = pickup;
        checkout.elements.enviar.disabled = !pickup;
    }
    for (const field of address.querySelectorAll('input, select')) {
        field.disabled = pickup;
        field.required = !pickup && field.hasAttribute('data-delivery-required');
    }
    showTotal();
}

function showChangeField() {
    const payingInCash = payment.value === '3';
    changeField.hidden = !payingInCash;
    changeInput.disabled = !payingInCash;
}

function showFormState() {
    showFulfillment();
    showChangeField();
}

neighborhood.addEventListener('change', showTotal);
for (const method of checkout.elements.recebimento) {
    method.addEventListener('change', showFulfillment);
}
payment.addEventListener('change', showChangeField);
window.addEventListener('pageshow', showFormState);
showFormState();
