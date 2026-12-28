/**
 * The tags field is checked again when its hidden input changes. Runs with "node --test tests/js/eztags.test.js".
 */
const { test } = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../bundle/Resources/public/admin/js/fieldType/eztags.js'), 'utf8');

/**
 * Loads the script the way the edit form does and returns what a change of the input reports.
 */
function changeTags({ required, from, to }) {
    const results = [];
    const field = {
        classList: { contains: (name) => required && name === 'ibexa-field-edit--required' },
        querySelector: () => ({ innerHTML: 'Tags' }),
    };
    const input = { value: from, closest: () => field };
    let notify;

    class BaseFieldValidator {
        constructor(config) {
            this.eventsMap = config.eventsMap;
        }

        // as in the admin interface: the callback gets the event unchanged
        init() {
            this.eventsMap.forEach((config) => {
                config.validateField = (event) => results.push(this[config.callback](event));
            });
        }
    }

    const window = {
        document: { querySelectorAll: () => [input] },
        ibexa: { BaseFieldValidator, errors: { emptyField: '{fieldName} is empty' } },
        MutationObserver: class {
            constructor(callback) {
                notify = () => callback([{ target: input }], this);
            }

            observe() {}
        },
    };

    vm.runInNewContext(script, { window, jQuery: () => ({ length: 1 }), MutationObserver: undefined });
    input.value = to;
    notify();

    return results[results.length - 1];
}

test('an emptied required field is an error', () => {
    const result = changeTags({ required: true, from: '5', to: '' });

    assert.strictEqual(result.isError, true);
    assert.strictEqual(result.errorMessage, 'Tags is empty');
});

test('a required field with a tag is valid', () => {
    assert.strictEqual(changeTags({ required: true, from: '', to: '5' }).isError, false);
});

test('an emptied optional field is valid', () => {
    assert.strictEqual(changeTags({ required: false, from: '5', to: '' }).isError, false);
});

test('nothing is checked while the tags stay the same', () => {
    assert.strictEqual(changeTags({ required: true, from: '', to: '' }), undefined);
});
