(function () {
    'use strict';
    document.querySelectorAll('.ouinpo-assignment-upload').forEach(function (form) {
        var select = form.querySelector('[name="ouinpo_assignment"]');
        var title = form.querySelector('[name="ouinpo_title"]');
        var freeTitle = select.value === '0' ? title.value : '';
        function update() {
            var assigned = select.value !== '0';
            title.readOnly = assigned;
            title.required = !assigned;
            var label = form.querySelector('[data-title-label]');
            if (label) label.textContent = assigned ? 'Titre généré automatiquement' : 'Titre (obligatoire)';
            title.value = assigned ? select.options[select.selectedIndex].dataset.title : freeTitle;
        }
        title.addEventListener('input', function () {
            if (select.value === '0') freeTitle = title.value;
        });
        select.addEventListener('change', update);
        update();
    });
})();
