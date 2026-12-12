import $ from 'jquery';
import select2 from 'select2';
import 'select2/dist/css/select2.css';
import '../css/repair-selects.css';

select2(window, $);

const plantSelect = document.getElementById('plant_id');
const machineSelect = document.getElementById('machine_id');
const partsList = document.getElementById('parts-list');
const partTemplate = document.getElementById('part-template').innerHTML;
const otherPartsList = document.getElementById('other-parts-list');
const otherPartTemplate = document.getElementById('other-part-template').innerHTML;
let nextPart = Number(partsList.dataset.nextIndex);
let nextOtherPart = Number(otherPartsList.dataset.nextIndex);

function filterOptions(select) {
    for (const option of select.options) {
        option.hidden = Boolean(option.value && option.dataset.plant !== plantSelect.value);
    }
    if (select.selectedOptions[0]?.hidden) select.value = '';
    $(select).trigger('change.select2');
}

function plantMatcher(params, option) {
    if (option.element?.hidden) return null;
    const term = (params.term || '').trim().toLocaleLowerCase();
    return !term || option.text.toLocaleLowerCase().includes(term) ? option : null;
}

function searchable(select, placeholder) {
    $(select).select2({ width: '100%', placeholder, matcher: plantMatcher });
    select.addEventListener('invalid', event => {
        event.preventDefault();
        $(select).select2('open');
    });
}

function updatePart(row) {
    const select = row.querySelector('.part-select');
    filterOptions(select);
    const option = select.selectedOptions[0];
    row.querySelector('.part-stock').textContent = option?.value
        ? `Available: ${option.dataset.stock} ${option.dataset.unit}`
        : '';
}

function setupPart(row) {
    const select = row.querySelector('.part-select');
    filterOptions(select);
    searchable(select, 'Select part');
    $(select).on('change', () => updatePart(row));
    updatePart(row);
}

function refresh() {
    filterOptions(machineSelect);
    partsList.querySelectorAll('.part-row').forEach(updatePart);
    const supplier = document.getElementById('repair_type').value === 'supplier';
    document.querySelectorAll('.supplier-field').forEach(field => { field.hidden = !supplier; });
}

filterOptions(machineSelect);
searchable(machineSelect, 'Select machine');
partsList.querySelectorAll('.part-row').forEach(setupPart);

document.getElementById('add-part').addEventListener('click', () => {
    partsList.insertAdjacentHTML('beforeend', partTemplate.replaceAll('__INDEX__', nextPart++));
    setupPart(partsList.lastElementChild);
});
partsList.addEventListener('click', event => {
    const button = event.target.closest('.remove-part');
    if (!button) return;
    const row = button.closest('.part-row');
    $(row.querySelector('.part-select')).select2('destroy');
    row.remove();
});
document.getElementById('add-other-part').addEventListener('click', () => {
    otherPartsList.insertAdjacentHTML('beforeend', otherPartTemplate.replaceAll('__INDEX__', nextOtherPart++));
});
otherPartsList.addEventListener('click', event => {
    const button = event.target.closest('.remove-other-part');
    if (button) button.closest('.other-part-row').remove();
});
otherPartsList.addEventListener('input', event => {
    if (event.target.matches('.other-part-price') && event.target.value !== '') {
        event.target.closest('.other-part-row')
            .querySelector('input[name$="[included_in_supplier_cost]"]')?.remove();
    }
});
plantSelect.addEventListener('change', refresh);
document.getElementById('repair_type').addEventListener('change', refresh);
refresh();
