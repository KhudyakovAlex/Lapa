import { test } from 'node:test';
import assert from 'node:assert/strict';
import { bindHub } from '../../resources/js/panel-forms.js';

test('Замены относятся к одной позиции и не копируются в следующую', () => {
    function makeSlot() {
        const select = { value: '10', focus() {} };
        const options = ['10', '11'].map(value => ({
            value, name: 'alternatives[42][0][]', checked: value === '11', parentElement: {},
        }));
        const summary = {};
        const details = { querySelectorAll: () => options, querySelector: () => summary, removeAttribute() {} };
        return {
            select, options, summary, details, cloneNode: makeSlot,
            querySelector: key => ({ select, details })[key],
        };
    }

    const first = makeSlot();
    const slots = [first];
    const group = { querySelectorAll: () => slots, querySelector: () => first, append: slot => slots.push(slot) };
    const add = { closest: () => group };
    bindHub({ querySelectorAll: () => [add] }, 'hub-model');
    assert.equal(first.options[0].parentElement.hidden, true);
    assert.equal(first.summary.textContent, 'Допустимые замены (1)');
    add.onclick();
    const second = slots[1];
    assert.equal(second.options[1].name, 'alternatives[42][1][]');
    assert.equal(second.options[1].checked, false);
    assert.equal(second.details.hidden, true);
    assert.equal(first.options[1].checked, true);
    first.select.value = '11';
    first.onchange();
    assert.equal(first.options[1].checked, false);
    assert.equal(first.options[0].parentElement.hidden, false);
    assert.equal(first.summary.textContent, 'Допустимые замены (0)');
});
