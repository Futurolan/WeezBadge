import 'bootstrap';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.min.css';
import './styles/app.css';

// Fenêtre de suppression : elle vise le badge dont on a cliqué la corbeille.
document.getElementById('deleteModal')?.addEventListener('show.bs.modal', (event) => {
    const modal = event.currentTarget;
    modal.querySelector('form').action = event.relatedTarget.dataset.url;
    modal.querySelector('[data-name]').textContent = event.relatedTarget.dataset.name;
});

// Un double clic ne doit pas créer deux fois les mêmes badges.
for (const form of document.querySelectorAll('form[data-once]')) {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sent) {
            event.preventDefault();
            return;
        }
        form.dataset.sent = '1';
    });
}
// Retour arrière du navigateur : la page revient telle quelle, il faut réarmer les formulaires.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-once]').forEach((form) => delete form.dataset.sent);
});
