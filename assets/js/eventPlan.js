// "Add row" in the plan editor: copies the row from the <template>, whose field names hold __name__ for the row's key
const rows = document.querySelector('#event-plan-edit tbody');
const template = document.querySelector('#event-plan-row');
const button = document.querySelector('#event-plan-add');

if (rows && template && button) {
    let key = Date.now(); // unique also among the rows that a refused form shows again

    const addRow = () => {
        const html = template.innerHTML.replaceAll('__name__', `n${key++}`);
        rows.insertAdjacentHTML('beforeend', html);

        return rows.lastElementChild;
    };

    button.hidden = false;
    button.addEventListener('click', () => addRow().querySelector('input')?.focus());
    if (rows.children.length === 0) {
        addRow();
    }
}

// A double click must not send the form twice; the server would refuse the second request as outdated
let sent = false;
rows?.closest('form').addEventListener('submit', (event) => {
    if (sent) {
        event.preventDefault();
    }
    sent = true;
});

// Back after saving: the page the browser kept is outdated, so load the current plan
window.addEventListener('pageshow', (event) => {
    if (event.persisted && sent) {
        window.location.reload();
    }
});
