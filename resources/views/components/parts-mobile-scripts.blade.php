<script>
    document.addEventListener('DOMContentLoaded', function () {
        function prepareTable(table) {
            const header = table.tHead?.rows[0];
            const body = table.tBodies[0];
            if (!header || !body || table.dataset.mobileReady) return;

            const headings = Array.from(header.cells, cell => cell.textContent.trim());
            if (headings.some(heading => !heading) || Array.from(header.cells).some(cell => cell.colSpan !== 1)) return;

            const editable = Boolean(body.querySelector('input:not([type="hidden"]), select, textarea'));
            table.classList.add('parts-mobile-table', editable ? 'parts-mobile-entry' : 'parts-mobile-list');
            table.closest('.table-responsive')?.classList.add('parts-mobile-ready');
            table.dataset.mobileReady = 'true';

            function labelRows() {
                for (const row of body.rows) {
                    for (const [index, cell] of Array.from(row.cells).entries()) {
                        if (cell.colSpan > 1 || !headings[index]) continue;
                        cell.dataset.mobileLabel = headings[index];
                        for (const control of cell.querySelectorAll('input:not([type="hidden"]), select, textarea')) {
                            if (!control.labels?.length && !control.hasAttribute('aria-label')) {
                                control.setAttribute('aria-label', headings[index]);
                            }
                        }
                    }
                }
            }

            labelRows();
            if (editable) new MutationObserver(labelRows).observe(body, { childList: true, subtree: true });
        }

        document.querySelectorAll('.parts-mobile-page .table-responsive table').forEach(prepareTable);
        for (const input of document.querySelectorAll('.parts-mobile-page form[method="GET"] input[type="date"]')) {
            if (!input.hasAttribute('aria-label') && !input.id) {
                input.setAttribute('aria-label', input.name === 'date_from' ? 'Date from' : 'Date to');
            }
        }
    });
</script>
