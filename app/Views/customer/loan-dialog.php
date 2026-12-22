<dialog class="bp-loan-dialog" id="fixed-history" aria-labelledby="history-title"
        data-history-csrf="<?= htmlspecialchars($_SESSION['history_csrf']) ?>">
    <button type="button" class="bp-loan-close" aria-label="Close history" data-close>&times;</button>
    <h3 id="history-title">Payment history</h3>
    <p aria-live="polite" data-history></p>
    <div class="bp-loan-scroll">
        <table hidden>
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Amount</th>
                    <th scope="col" data-loan-column>Principal</th>
                    <th scope="col" data-loan-column>Interest</th>
                    <th scope="col" data-loan-column>Penalty</th>
                    <th scope="col" data-loan-column>Balance after</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</dialog>
