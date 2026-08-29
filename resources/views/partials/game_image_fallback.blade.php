{{-- Fallback global de imagens de jogo.
     Os banners (site/images/{tid}.jpg) faltam em ~metade dos títulos no B2, mas os
     ícones (site/images/{tid}_icon.jpg) existem em ~100%. Este handler intercepta o
     erro de carregamento de qualquer <img> de arte de jogo e degrada em cascata:
       banner  ->  ícone  ->  placeholder
     Cobre todas as telas de uma vez, sem tocar em cada view. Só age em URLs sob
     /site/images/ (não mexe em avatares/outras imagens). --}}
@once
<script>
(function () {
    var PLACEHOLDER = @json(asset('assets/nogameimage.jpg'));

    function step(img) {
        var src = img.getAttribute('src') || '';
        var state = img.getAttribute('data-nps-imgfb') || '';

        // banner "{tid}.jpg" (sem _icon) → tenta o ícone.
        // Reescreve só o nome do arquivo, preservando domínio/CDN e query da URL.
        if (state === '' && /\/site\/images\/[0-9A-Fa-f]{16}\.jpg(\?|#|$)/.test(src)) {
            img.setAttribute('data-nps-imgfb', 'icon');
            img.src = src.replace(/(\/site\/images\/[0-9A-Fa-f]{16})\.jpg/, '$1_icon.jpg');
            return true;
        }

        // qualquer outra arte de jogo que falhou (ícone incluído) → placeholder, uma vez
        if (state !== 'done' && src.indexOf(PLACEHOLDER) === -1) {
            img.setAttribute('data-nps-imgfb', 'done');
            img.onerror = null;
            img.src = PLACEHOLDER;
            return true;
        }
        return false;
    }

    document.addEventListener('error', function (e) {
        var img = e.target;
        if (!img || img.tagName !== 'IMG') return;
        var src = img.getAttribute('src') || '';
        if (src.indexOf('/site/images/') === -1) return;   // só arte de jogo
        if (step(img)) {
            // impede o onerror inline (que iria direto pro placeholder, pulando o ícone)
            e.stopImmediatePropagation();
        }
    }, true); // fase de captura: roda antes do onerror inline do próprio <img>
})();
</script>
@endonce
