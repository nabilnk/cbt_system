import assert from 'node:assert/strict';
import test from 'node:test';
import examSessionForm from '../../resources/js/components/exam-session-form.js';

const catalog = [
    { ref: '1:1', minutes: 30, classIds: ['A', 'B'] },
    { ref: '2:1', minutes: 30, classIds: ['A', 'B'] },
    { ref: '3:1', minutes: 30, classIds: ['B', 'C'] },
    { ref: '4:1', minutes: 30, classIds: ['C'] },
];

function form(refs, classIds = [], hasClassError = false) {
    const state = examSessionForm({
        refs, catalog, availableClassIds: ['A', 'B', 'C'], classIds,
        mode: 'selected', studentIds: [], hasClassError,
    });
    state.$watch = (field, callback) => {
        assert.equal(field, 'refs');
        state.changePackages = (next) => {
            state.refs = next;
            callback();
        };
    };
    state.init();
    return state;
}

test('uses all chosen package targets and requires explicit class selection', () => {
    for (const refs of [['1:1'], ['1:1', '2:1']]) {
        const state = form(refs);
        assert.deepEqual(state.eligibleClassIds, ['A', 'B']);
        assert.equal(state.canSave, false);
        assert.deepEqual(state.classIds, []);
    }
    const state = form(['1:1', '3:1']);
    assert.deepEqual(state.eligibleClassIds, ['B']);
    state.selectAllClasses();
    assert.deepEqual(state.classIds, ['B']);
    assert.deepEqual(state.studentIds, []);
    assert.equal(state.canSave, true);
});

test('keeps only valid classes on package changes and blocks an empty intersection', () => {
    const state = form(['1:1'], ['A', 'B']);
    state.changePackages(['1:1', '3:1']);
    assert.deepEqual(state.classIds, ['B']);
    assert.equal(state.removedClasses, true);
    state.changePackages(['1:1', '4:1']);
    assert.deepEqual(state.eligibleClassIds, []);
    assert.deepEqual(state.classIds, []);
    assert.equal(state.canSave, false);
    state.changePackages(['1:1']);
    assert.deepEqual(state.classIds, []);
});

test('keeps valid edit and old input classes, including while reselecting a stale reference', () => {
    const edit = form(['1:1', '2:1'], ['A']);
    assert.deepEqual(edit.classIds, ['A']);
    assert.equal(edit.canSave, true);
    const stale = form(['1:0'], ['B']);
    assert.equal(stale.canSave, false);
    stale.changePackages(['1:1']);
    assert.deepEqual(stale.classIds, ['B']);
    const validation = form(['1:1', '3:1'], ['A', 'B'], true);
    assert.deepEqual(validation.classIds, ['B']);
    assert.equal(validation.removedClasses, false);
});
