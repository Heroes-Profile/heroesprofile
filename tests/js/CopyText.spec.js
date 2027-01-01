import { afterEach, describe, expect, it, vi } from 'vitest';
import { copyText } from '../../resources/js/utils/copyText.js';

describe('copying text', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('uses the clipboard where there is one', async () => {
        const writeText = vi.fn(() => Promise.resolve());
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        vi.stubGlobal('isSecureContext', true);
        await copyText('Hello');
        expect(writeText).toHaveBeenCalledWith('Hello');
    });

    it('falls back to a field without one, and says when that is refused', async () => {
        vi.stubGlobal('navigator', {});
        let copied = null;
        document.execCommand = vi.fn(() => { copied = document.querySelector('textarea').value; return true; });
        await copyText('Hello');
        expect(copied).toBe('Hello');
        expect(document.querySelector('textarea')).toBeNull();

        document.execCommand = vi.fn(() => false);
        await expect(copyText('Hello')).rejects.toThrow();
    });
});
