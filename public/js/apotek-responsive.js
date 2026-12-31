/* Enhance only opted-in, single-header record lists. Native tables remain usable without JS. */
(function () {
    'use strict';
    document.querySelectorAll('.record-view').forEach(function (wrapper, index) {
        const table = wrapper.querySelector(':scope > table');
        if (!table || !table.tHead || table.tHead.rows.length !== 1) return;
        const headers = Array.from(table.tHead.rows[0].cells);
        const rows = Array.from(table.tBodies).flatMap(body => Array.from(body.rows));
        if (!headers.length || headers.some(cell => cell.colSpan !== 1 || cell.rowSpan !== 1)) return;
        if (rows.some(row => {
            const cells = Array.from(row.cells);
            return !(cells.length === 1 && cells[0].colSpan === headers.length)
                && (cells.length !== headers.length || cells.some(cell => cell.colSpan !== 1 || cell.rowSpan !== 1));
        })) return;

        const labels = headers.map(cell => cell.textContent.trim());
        table.setAttribute('role', 'table');
        table.tHead.setAttribute('role', 'rowgroup');
        table.tHead.rows[0].setAttribute('role', 'row');
        headers.forEach(cell => { cell.setAttribute('role', 'columnheader'); cell.scope = 'col'; });
        Array.from(table.tBodies).forEach(body => body.setAttribute('role', 'rowgroup'));
        rows.forEach(function (row) {
            row.setAttribute('role', 'row');
            Array.from(row.cells).forEach(function (cell, column) {
                cell.setAttribute('role', 'cell');
                if (cell.colSpan > 1) return;
                const label = document.createElement('span');
                label.className = 'record-label';
                label.setAttribute('aria-hidden', 'true');
                label.textContent = labels[column];
                const value = document.createElement('div');
                value.className = 'record-value';
                while (cell.firstChild) value.appendChild(cell.firstChild);
                cell.append(label, value);
                if (labels[column].toLocaleLowerCase('id') === 'aksi') cell.classList.add('record-actions');
            });
        });

        const tableId = table.id || ('record-table-' + (index + 1));
        table.id = tableId;
        const controls = document.createElement('div');
        controls.className = 'record-switch';
        const title = document.createElement('span');
        title.className = 'small text-muted fw-semibold';
        title.textContent = 'Tampilan data';
        const group = document.createElement('div');
        group.className = 'btn-group';
        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', 'Tampilan data');
        function makeButton(label) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-success';
            button.textContent = label;
            button.setAttribute('aria-controls', tableId);
            return button;
        }
        const cards = makeButton('Kartu');
        const grid = makeButton('Tabel');
        function setMode(useCards) {
            wrapper.classList.toggle('cards-mode', useCards);
            cards.setAttribute('aria-pressed', String(useCards));
            grid.setAttribute('aria-pressed', String(!useCards));
        }
        cards.addEventListener('click', () => setMode(true));
        grid.addEventListener('click', () => setMode(false));
        group.append(cards, grid);
        controls.append(title, group);
        wrapper.before(controls);
        setMode(true);
    });
}());
