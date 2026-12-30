import 'bootstrap';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.min.css';
import './styles/app.css';

// Fenêtres de suppression et de renvoi : elles visent le badge dont on a cliqué le bouton.
for (const modal of document.querySelectorAll('#deleteModal, #resendModal')) {
    modal.addEventListener('show.bs.modal', (event) => {
        const { url, name, email } = event.relatedTarget.dataset;
        modal.querySelector('form').action = url;
        modal.querySelector('[data-name]').textContent = name;
        const address = modal.querySelector('[data-email]');
        if (address) address.textContent = email;
    });
}

// Montre la casse des noms dès qu'on quitte un champ modifié. Le serveur applique la même règle (src/Badge/NameCase.php).
const nameCase = {
    last: (name) => name.toLocaleUpperCase('fr'),
    first: (name) => name.toLocaleLowerCase('fr').replace(/(?<![^\s\-'’.])\p{L}/gu, (letter) => letter.toLocaleUpperCase('fr')),
};
for (const input of document.querySelectorAll('[data-name-case]')) {
    input.addEventListener('change', () => {
        input.value = nameCase[input.dataset.nameCase](input.value.trim().replace(/\s+/g, ' '));
    });
}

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

// Choix clair, sombre ou automatique (le script de base.html.twig l'applique et le mémorise).
const theme = document.getElementById('theme');
if (theme) {
    const cocher = () => { theme.querySelector(`[value="${window.theme.lire()}"]`).checked = true; };
    cocher();
    theme.hidden = false;
    theme.addEventListener('change', (event) => window.theme.choisir(event.target.value));
    // Changement fait dans un autre onglet, ou retour arrière du navigateur.
    window.addEventListener('storage', cocher);
    window.addEventListener('pageshow', cocher);
}
