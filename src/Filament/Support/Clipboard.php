<?php

namespace Kindaw\Modboard\Filament\Support;

/**
 * Alpine x-data for the Copy and Paste buttons. The async Clipboard API is tried first; it is missing
 * outside a secure context (plain http on a LAN address) and can be refused by the browser, so:
 * - copyText(el) falls back to selecting the text of el (a <pre> or an <input>) and document.execCommand('copy');
 *   if that fails too the text stays selected and the user is told to press Ctrl+C;
 * - paste() falls back to focusing the box ($refs.box) and telling the user to press Ctrl+V.
 * Never a silent failure. Single quotes only: the strings go into a double-quoted HTML attribute.
 */
final class Clipboard
{
    /** x-data with copyText(el), copied (true for a moment after a copy) and manual (the "press Ctrl+C" hint). */
    public static function copyData(): string
    {
        return <<<'JS'
{
    copied: false,
    manual: false,
    pick(el) {
        el.focus({ preventScroll: true });
        if (typeof el.select === 'function') { el.select(); return; }
        const range = document.createRange();
        range.selectNodeContents(el);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
    },
    done() {
        this.copied = true;
        setTimeout(() => { this.copied = false }, 1500);
    },
    async copyText(el) {
        this.copied = false;
        this.manual = false;
        const text = typeof el.value === 'string' ? el.value : el.textContent;
        if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
            try { await navigator.clipboard.writeText(text); this.done(); return; } catch (e) {}
        }
        this.pick(el);
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        if (ok) { this.done(); } else { this.manual = true; }
    },
}
JS;
    }

    /** x-data with paste() for the import box ($refs.box) and hint (the "press Ctrl+V" message). */
    public static function pasteData(): string
    {
        return <<<'JS'
{
    hint: false,
    async paste() {
        this.hint = false;
        let text = '';
        try {
            if (! (window.isSecureContext && navigator.clipboard && navigator.clipboard.readText)) { throw new Error('no clipboard'); }
            text = await navigator.clipboard.readText();
        } catch (e) {}
        if (text.trim() === '') {
            this.hint = true;
            this.$refs.box.focus();
            this.$refs.box.select();
            return;
        }
        this.$wire.set('importText', text);
    },
}
JS;
    }
}
