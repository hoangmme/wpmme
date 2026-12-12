/**
 * MMe Core: "Thông tin chính" button for the classic editor.
 * - Cursor inside a bullet list  -> wraps that list in the box.
 * - Cursor inside an existing box -> removes the box, keeps the list.
 * - Anywhere else                 -> inserts an empty box with 3 bullets.
 */
(function () {
    tinymce.PluginManager.add('mme_key_info', function (editor) {
        var TITLE = 'Thông tin chính';

        function titleHtml() {
            return '<p class="mme-key-info__title">' + TITLE + '</p>';
        }

        function run() {
            var dom = editor.dom;
            var node = editor.selection.getNode();
            var box = dom.getParent(node, 'div.mme-key-info');

            editor.undoManager.transact(function () {
                if (box) {
                    // Unwrap: drop the title, keep the list as normal content.
                    var title = dom.select('p.mme-key-info__title', box);
                    if (title.length) {
                        dom.remove(title[0]);
                    }
                    dom.remove(box, true);
                    return;
                }

                var list = dom.getParent(node, 'ul,ol');
                // Use the outermost list when the cursor is in a nested one.
                while (list && dom.getParent(list.parentNode, 'ul,ol')) {
                    list = dom.getParent(list.parentNode, 'ul,ol');
                }

                if (list) {
                    var wrap = dom.create('div', { 'class': 'mme-key-info' });
                    list.parentNode.insertBefore(wrap, list);
                    wrap.innerHTML = titleHtml();
                    wrap.appendChild(list);
                    return;
                }

                editor.insertContent(
                    '<div class="mme-key-info">' + titleHtml() +
                    '<ul><li><strong>Ý chính 1:</strong> nội dung</li>' +
                    '<li><strong>Ý chính 2:</strong> nội dung</li>' +
                    '<li><strong>Ý chính 3:</strong> nội dung</li></ul></div><p>&nbsp;</p>'
                );
            });
            editor.nodeChanged();
        }

        editor.addButton('mme_key_info', {
            text: 'Thông tin chính',
            icon: false,
            tooltip: 'Chèn / bỏ khung "Thông tin chính" (đặt con trỏ trong danh sách để bọc danh sách đó)',
            onclick: run,
            onPostRender: function () {
                var btn = this;
                editor.on('NodeChange', function (e) {
                    btn.active(!!editor.dom.getParent(e.element, 'div.mme-key-info'));
                });
            }
        });

        editor.addCommand('mmeKeyInfo', run);
    });
})();
