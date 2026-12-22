(() => {
    const dialog = document.getElementById('fixed-history');
    if (!dialog) return;

    const title = dialog.querySelector('h3');
    const status = dialog.querySelector('[data-history]');
    const table = dialog.querySelector('table');
    const body = table.tBodies[0];
    const empty = 'No payment history recorded yet.';
    const currency = document.documentElement.dataset.currencySymbol;
    const money = value => value == null || value === '' || !Number.isFinite(Number(value))
        ? '—'
        : currency + ' ' + Number(value).toLocaleString('en-US', {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    let activeRequest;

    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => activeRequest?.abort());

    document.querySelectorAll('[data-history-url]').forEach(link => {
        link.addEventListener('click', async event => {
            event.preventDefault();
            activeRequest?.abort();
            activeRequest = new AbortController();
            const {signal} = activeRequest;
            const {historyUrl, cardName, category} = link.dataset;
            const isLoan = category === 'loan';
            title.textContent = cardName + ' — Payment history';
            body.replaceChildren();
            table.hidden = true;
            status.textContent = historyUrl ? 'Loading payments…' : empty;
            dialog.showModal();
            if (!historyUrl) return;

            try {
                const response = await fetch(historyUrl, {
                    method: 'GET',
                    headers: {'X-History-CSRF': dialog.dataset.historyCsrf},
                    signal
                });
                if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                    throw new Error('History unavailable');
                }
                const result = await response.json();
                if (signal.aborted) return;
                if (!result.payments.length) {
                    status.textContent = empty;
                    return;
                }
                status.textContent = 'Total paid ' + money(result.total_paid);
                if (isLoan) status.textContent += ' · Remaining balance ' + money(result.remaining_principal);
                table.querySelectorAll('[data-loan-column]').forEach(column => column.hidden = !isLoan);
                for (const payment of result.payments) {
                    const row = body.insertRow();
                    const date = row.insertCell();
                    date.textContent = payment.paid_at?.slice(0, 10) || '—';
                    if (payment.note) {
                        const note = document.createElement('small');
                        note.textContent = payment.note;
                        date.append(note);
                    }
                    row.insertCell().textContent = money(payment.amount_paid);
                    if (isLoan) {
                        for (const key of ['principal_portion', 'interest_portion', 'penalty_paid', 'balance_after']) {
                            row.insertCell().textContent = money(payment[key]);
                        }
                    }
                }
                table.hidden = false;
            } catch {
                if (!signal.aborted) status.textContent = 'Could not load history. Refresh the page and try again.';
            }
        });
    });
})();
