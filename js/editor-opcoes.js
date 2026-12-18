const editor = document.querySelector('[data-editor-opcoes]');
const field = editor.querySelector('[name="option_groups"]');
const groups = editor.querySelector('[data-grupos]');
const groupTemplate = editor.querySelector('[data-grupo-template]');
const optionTemplate = editor.querySelector('[data-opcao-template]');

function addOption(list, option = { name: '', cents: 0 }) {
    const row = optionTemplate.content.firstElementChild.cloneNode(true);
    row.querySelector('[data-nome]').value = option.name;
    row.querySelector('[data-preco]').value = (option.cents / 100).toFixed(2);
    row.querySelector('[data-remover-opcao]').onclick = () => row.remove();
    list.append(row);
}

function addGroup(group = { title: '', min: 0, max: 1, options: [{ name: '', cents: 0 }] }) {
    const row = groupTemplate.content.firstElementChild.cloneNode(true);
    row.querySelector('[data-titulo]').value = group.title;
    row.querySelector('[data-min]').value = group.min;
    row.querySelector('[data-max]').value = group.max;
    const options = row.querySelector('[data-opcoes]');
    group.options.forEach(option => addOption(options, option));
    row.querySelector('[data-add-opcao]').onclick = () => addOption(options);
    row.querySelector('[data-remover-grupo]').onclick = () => row.remove();
    groups.append(row);
}

JSON.parse(field.value).forEach(group => addGroup(group));
editor.querySelector('[data-add-grupo]').onclick = () => addGroup();
editor.closest('form').addEventListener('submit', () => {
    field.value = JSON.stringify(Array.from(groups.children, group => ({
        title: group.querySelector('[data-titulo]').value,
        min: group.querySelector('[data-min]').valueAsNumber,
        max: group.querySelector('[data-max]').valueAsNumber,
        options: Array.from(group.querySelectorAll('[data-opcao]'), option => ({
            name: option.querySelector('[data-nome]').value,
            cents: Math.round(option.querySelector('[data-preco]').valueAsNumber * 100),
        })),
    })));
});
