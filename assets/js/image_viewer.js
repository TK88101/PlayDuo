// U03 商品詳細：スクリーンショットをクリックすると画面いっぱいに拡大する（画像ビューワー）
// JS が動かないときは、リンクのとおり画像だけのページが開く
(() => {
    'use strict';

    const viewer = document.getElementById('image-viewer');
    const viewerImage = document.getElementById('image-viewer-img');
    if (!viewer || !viewerImage || typeof viewer.showModal !== 'function') {
        return;
    }

    const openViewer = (event) => {
        // Ctrl／Cmd／Shift／Alt を押しながらのクリックは、ブラウザの動き（別タブなど）に任せる
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        viewerImage.src = event.currentTarget.href;
        viewer.showModal();
    };

    document.querySelectorAll('.screenshot-link').forEach((link) => {
        link.addEventListener('click', openViewer);
    });

    // 画像・背景・×のどこを押しても閉じる（Esc は dialog の標準の動き）
    viewer.addEventListener('click', () => viewer.close());
})();
