/**
 * Companion to the `.table-stack` card rules in resources/css/app.css.
 *
 * On phones a labelled cell shows its `data-label` in a fixed column on the
 * left. Two things cannot be decided in CSS alone, so they are marked here:
 *
 *   .stack-label-long  the label is wider than the label column, so it goes
 *                      above the value instead of wrapping onto two lines
 *   .stack-empty       the cell has no content (whitespace only), so the
 *                      line is hidden instead of showing a bare label
 *
 * Both classes only have an effect under 768px. Rows rendered later (Alpine,
 * fetch, row templates) are picked up by a MutationObserver.
 */

const CELL_SELECTOR = '.table-stack > * > tr > [data-label]';
const LABEL_COLUMN_PX = 104;
const CONTENT_SELECTOR = 'input, select, textarea, button, img, svg, canvas, i, a[href], template';

const labelWidths = new Map();
let measureContext = null;

function isLabelTooLong(label) {
    if (!labelWidths.has(label)) {
        if (measureContext === null) {
            measureContext = document.createElement('canvas').getContext('2d');
            measureContext.font = `600 12px ${getComputedStyle(document.body).fontFamily}`;
        }

        labelWidths.set(label, measureContext.measureText(label).width > LABEL_COLUMN_PX);
    }

    return labelWidths.get(label);
}

function isEmptyCell(cell) {
    return cell.textContent.trim() === '' && cell.querySelector(CONTENT_SELECTOR) === null;
}

function refineCell(cell) {
    cell.classList.toggle('stack-label-long', isLabelTooLong(cell.dataset.label));

    if (cell.tagName === 'TD') {
        cell.classList.toggle('stack-empty', isEmptyCell(cell));
    }
}

function refineWithin(root) {
    if (root.matches(CELL_SELECTOR)) {
        refineCell(root);
    }

    root.querySelectorAll(CELL_SELECTOR).forEach(refineCell);
}

function handleMutations(mutations) {
    const cells = new Set();

    mutations.forEach((mutation) => {
        const target = mutation.target.nodeType === Node.ELEMENT_NODE ? mutation.target : mutation.target.parentElement;
        const owner = target?.closest('[data-label]');

        if (owner?.matches(CELL_SELECTOR)) {
            cells.add(owner);
        }

        mutation.addedNodes.forEach((node) => {
            if (node.nodeType === Node.ELEMENT_NODE) {
                refineWithin(node);
            }
        });
    });

    cells.forEach(refineCell);
}

function start() {
    refineWithin(document.body);

    new MutationObserver(handleMutations).observe(document.body, {
        childList: true,
        subtree: true,
        characterData: true,
    });

    document.fonts?.ready.then(() => {
        labelWidths.clear();
        measureContext = null;
        refineWithin(document.body);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
