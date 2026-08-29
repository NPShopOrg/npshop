/* NPShop runtime i18n patcher: translates remaining hardcoded PT strings in DOM. */
(function () {
    var locale = document.documentElement.getAttribute('lang') || 'pt';
    var map = window.__NPSHOP_I18N_MAP || null;
    if (!map || typeof map !== 'object') return;

    var shouldSkip = function (node) {
        if (!node || !node.parentNode) return true;
        var parent = node.parentNode;
        if (parent.nodeType !== 1) return true;
        var tag = parent.tagName;
        if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'NOSCRIPT' || tag === 'CODE' || tag === 'PRE' || tag === 'TEXTAREA') return true;
        if (parent.closest && parent.closest('[data-no-auto-i18n="1"]')) return true;
        return false;
    };

    var normalize = function (value) {
        if (typeof value !== 'string') return '';
        return value.replace(/\s+/g, ' ').trim();
    };

    var replaceIfFound = function (value) {
        var key = normalize(value);
        if (!key || !Object.prototype.hasOwnProperty.call(map, key)) return value;
        var translated = map[key];
        return typeof translated === 'string' && translated !== '' ? translated : value;
    };

    var patchTextNodes = function () {
        var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);
        var node;
        while ((node = walker.nextNode())) {
            if (shouldSkip(node)) continue;
            var original = node.nodeValue;
            var trimmed = normalize(original);
            if (!trimmed) continue;
            var translated = replaceIfFound(trimmed);
            if (translated !== trimmed) {
                var leading = original.match(/^\s*/);
                var trailing = original.match(/\s*$/);
                node.nodeValue = (leading ? leading[0] : '') + translated + (trailing ? trailing[0] : '');
            }
        }
    };

    var attrList = ['placeholder', 'title', 'aria-label', 'aria-placeholder', 'alt', 'value'];
    var patchAttributes = function () {
        var elements = document.querySelectorAll('[placeholder],[title],[aria-label],[aria-placeholder],[alt],input[type="button"],input[type="submit"],button[value]');
        for (var i = 0; i < elements.length; i++) {
            var el = elements[i];
            if (el.closest && el.closest('[data-no-auto-i18n="1"]')) continue;
            for (var j = 0; j < attrList.length; j++) {
                var attr = attrList[j];
                if (!el.hasAttribute(attr)) continue;
                var current = el.getAttribute(attr);
                if (!current) continue;
                var translated = replaceIfFound(current);
                if (translated !== current) el.setAttribute(attr, translated);
            }
        }
    };

    var patchDocumentMeta = function () {
        if (document.title) document.title = replaceIfFound(document.title);
        var metas = document.querySelectorAll('meta[name="description"],meta[property="og:title"],meta[property="og:description"]');
        for (var i = 0; i < metas.length; i++) {
            var meta = metas[i];
            var content = meta.getAttribute('content');
            if (!content) continue;
            var translated = replaceIfFound(content);
            if (translated !== content) meta.setAttribute('content', translated);
        }
    };

    var run = function () {
        if (locale === 'pt' || locale === 'pt-BR') return;
        patchDocumentMeta();
        patchTextNodes();
        patchAttributes();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
})();
