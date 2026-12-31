import { createElement as createIcon, X } from 'lucide';

export function bindModel(root) {

    (function () {
        var input = root.querySelector('#photo');
        var list = root.querySelector('#photo-list');
        var addTile = root.querySelector('#photo-add');
        var hint = root.querySelector('#photo-hint');
        if (!input || input.matches(':disabled') || !list || !addTile) return;
        var pending = [];

        function render() {
            list.querySelectorAll('.photo-pending-item').forEach(function (el) { el.remove(); });
            pending.forEach(function (file, index) {
                var item = document.createElement('div');
                item.className = 'photo-item photo-pending-item';
                var img = document.createElement('img');
                img.className = 'photo-preview';
                img.src = URL.createObjectURL(file);
                img.onload = () => URL.revokeObjectURL(img.src);
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn service-action btn-danger';
                btn.title = 'Убрать фото';
                btn.setAttribute('aria-label', btn.title);
                btn.append(createIcon(X, { 'aria-hidden': 'true' }));
                btn.onclick = function () {
                    pending.splice(index, 1);
                    sync();
                };
                item.appendChild(img);
                item.appendChild(btn);
                list.insertBefore(item, addTile);
            });
        }

        function sync() {
            var dt = new DataTransfer();
            pending.forEach(function (file) { dt.items.add(file); });
            input.files = dt.files;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            render();
        }

        root.querySelector('#photo-pick').addEventListener('click', function () {
            input.click();
        });

        root.querySelector('#photo-paste').addEventListener('click', function () {
            if (navigator.clipboard && navigator.clipboard.read) {
                navigator.clipboard.read().then(function (clipItems) {
                    var found = false;
                    clipItems.forEach(function (clipItem) {
                        var type = clipItem.types.find(function (t) { return t.indexOf('image/') === 0; });
                        if (!type) return;
                        found = true;
                        clipItem.getType(type).then(function (blob) {
                            var ext = type.split('/')[1] || 'png';
                            pending.push(new File([blob], 'clipboard.' + ext, { type: type }));
                            sync();
                        });
                    });
                    if (!found && hint) hint.textContent = 'В буфере нет картинки — скопируйте изображение или нажмите Ctrl+V.';
                }).catch(function () {
                    if (hint) hint.textContent = 'Браузер не дал доступ к буферу — нажмите Ctrl+V.';
                });
            } else if (hint) {
                hint.textContent = 'Нажмите Ctrl+V, чтобы вставить фото из буфера.';
            }
        });

        input.addEventListener('change', function () {
            pending = pending.concat(Array.prototype.slice.call(input.files));
            sync();
        });

        root.addEventListener('paste', function (event) {
            var items = event.clipboardData && event.clipboardData.items;
            if (!items) return;
            var added = false;
            for (var i = 0; i < items.length; i++) {
                if (items[i].kind === 'file' && items[i].type.indexOf('image/') === 0) {
                    var file = items[i].getAsFile();
                    if (file) {
                        pending.push(file);
                        added = true;
                    }
                }
            }
            if (added) {
                sync();
                event.preventDefault();
            }
        });
    })();
}
