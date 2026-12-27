/* Budgets page: live totals, loan calculator and Suggest Plan. Nothing is saved until a save button is clicked. */
(() => {
    const byId = id => document.getElementById(id);
    const form = byId('budgetForm');
    const savings = byId('savings');
    const cents = n => Math.round((n + Number.EPSILON) * 100) / 100;
    const amount = input => Math.max(0, parseFloat(input.value) || 0);
    const group = name => [...form.querySelectorAll(`[data-group="${name}"]`)];
    const total = name => group(name).reduce((sum, input) => sum + amount(input), 0);
    const money = n => (n < 0 ? '-' : '') + document.documentElement.dataset.currencySymbol + ' '
        + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // ===== Totals =====
    function updateTotals() {
        byId('totalIncome').textContent = money(total('income'));
        byId('totalSavings').textContent = money(amount(savings));
        byId('householdBudget').textContent = money(total('fixed') + total('variable'));
    }

    // ===== Save buttons: each one saves only its own part =====
    const edited = new Set(); // parts with changes that are not saved
    let sent = false;         // a double click cannot save or pay twice
    form.addEventListener('input', event => {
        if (event.target.form === form) edited.add(event.target.closest('[data-part]').dataset.part);
    });
    form.querySelectorAll('[data-save]').forEach(button => button.addEventListener('click', () => {
        const part = button.dataset.save;
        const fields = [...form.querySelectorAll(`[data-part="${part}"] input`)].filter(input => input.form === form);
        const wrong = fields.find(input => !input.checkValidity());
        if (wrong?.closest('details')) wrong.closest('details').open = true; // a closed loan cannot show its message
        if (sent || (wrong && !wrong.reportValidity())) return;
        const others = [...edited].filter(name => name !== part).map(name => name === 'income' ? name : name + ' expenses');
        if (others.length && !confirm(`You also changed your ${others.join(' and ')}. Those changes are not saved and will be lost. Continue?`)) return;
        sent = true;
        byId('budgetAction').value = part;
        form.submit();
    }));

    // When the total income changes, the variable expenses go back to 0.
    const savedIncome = total('income');
    group('income').forEach(input => input.addEventListener('change', () => {
        const changed = cents(total('income') - savedIncome) !== 0;
        group('variable').forEach(field => { field.value = changed ? 0 : field.defaultValue; });
        suggested = false;
        updateTotals();
    }));

    // When a variable expense changes, savings becomes what is left of the income.
    group('variable').forEach(input => input.addEventListener('input', () => {
        savings.value = Math.max(0, cents(total('income') - total('fixed') - total('variable')));
    }));

    // ===== Paid it buttons =====
    [byId('payForm'), byId('billForm')].forEach(payForm => payForm.addEventListener('submit', event => {
        const what = payForm.id === 'billForm'
            ? `${byId('bill').value} bill: ${money(amount(byId('billAmount')))}`
            : event.submitter.textContent;
        const warning = edited.size ? '\n\nYou have changes that are not saved. They will be lost.' : '';
        if (sent || !confirm(`Record this payment?\n${what}${warning}`)) { event.preventDefault(); return; }
        sent = true;
    }));

    // ===== Loan calculator (reducing balance) =====
    // Pays month by month: interest first, the rest reduces the balance. The last month clears it.
    function simulate(balance, monthlyRate, emi, monthsLeft) {
        let interestTotal = 0, count = 0, first = 0;
        while (balance > 0 && count < monthsLeft) {
            count++;
            const interest = cents(balance * monthlyRate);
            const paid = count === monthsLeft ? balance : Math.min(balance, cents(emi - interest));
            if (count === 1) first = cents(paid + interest);
            balance = cents(balance - paid);
            interestTotal = cents(interestTotal + interest);
        }
        return { count, interest: interestTotal, first };
    }

    // The same day of a later month, or its last day (31 Jan + 1 month = 28 or 29 Feb).
    function payoffDate(due, monthsLater) {
        if (!due.value) return 'Set the due date';
        const [y, m, d] = due.value.split('-').map(Number);
        const lastDay = new Date(y, m + monthsLater, 0).getDate();
        return new Date(y, m - 1 + monthsLater, Math.min(d, lastDay))
            .toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function updateLoan(box) {
        const [principal, rate, months] = ['principal', 'rate', 'months'].map(name => box.querySelector(`[name$="[${name}]"]`));
        const due = byId(box.dataset.due), installment = byId(box.dataset.installment);
        const p = amount(principal), n = Math.floor(amount(months)), r = amount(rate) / 1200;
        const paidThisMonth = Boolean(box.dataset.paid);
        const show = values => box.querySelectorAll('[data-result]').forEach(el => { el.textContent = values[el.dataset.result] ?? '—'; });
        [rate, months, due].forEach(input => { input.required = p > 0; });
        if (!p || !n || n > 600) { installment.value = 0; show({}); return; }

        const emi = cents(r ? p * r / (1 - (1 + r) ** -n) : p / n);
        const balance = box.dataset.balance === '' ? p : Number(box.dataset.balance);
        const normal = simulate(balance, r, emi, n - Number(box.dataset.paidCount));
        if (!paidThisMonth) installment.value = normal.first;
        const next = paidThisMonth ? 1 : 0; // this month is done, so the next payment is next month
        show({ balance: money(balance), payment: money(emi), interest: money(normal.interest), payoff: payoffDate(due, normal.count - 1 + next) });
    }
    const updateLoans = () => form.querySelectorAll('[data-loan]').forEach(updateLoan);

    // ===== Suggest Plan =====
    let suggested = false;
    byId('suggestBtn')?.addEventListener('click', () => {
        const left = cents(total('income') - total('fixed'));
        if (left <= 0) {
            alert(total('income') ? 'Your fixed expenses use all of your income, so there is nothing left to divide.' : 'Add your monthly income first.');
            return;
        }
        const percentages = JSON.parse(form.dataset.percentages)[byId('planSelect').value] || {};
        group('variable').forEach(input => { input.value = Math.floor(cents(left * (percentages[input.dataset.id] || 0) / 100)); });
        savings.value = cents(left - total('variable')); // the rest is savings
        suggested = true;
        edited.add('variable');
        updateTotals();
    });

    // After Suggest Plan, saving less gives more to Other, and saving more takes it from Other.
    savings.addEventListener('input', () => {
        if (!suggested) return;
        const other = group('variable').find(input => input.dataset.name === 'Other');
        if (other) other.value = Math.max(0, cents(total('income') - total('fixed') - (total('variable') - amount(other)) - amount(savings)));
    });

    form.addEventListener('input', () => { updateLoans(); updateTotals(); });
    updateLoans();
    updateTotals();
})();
