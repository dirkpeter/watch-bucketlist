// Text size per device (wiki "Design", Darstellung): Normal, Groß, Sehr groß.
// Stored in localStorage; applied as data-text-size on <html> ("large",
// "xlarge"; nothing for normal). web/public/theme-init.js applies the stored
// value before the first paint with the same key and values.

export type TextSize = 'normal' | 'large' | 'xlarge';

export const TEXT_SIZE_KEY = 'flimmer-text-size';

export const TEXT_SIZES: ReadonlyArray<{ value: TextSize; label: string }> = [
  { value: 'normal', label: 'Normal' },
  { value: 'large', label: 'Groß' },
  { value: 'xlarge', label: 'Sehr groß' },
];

export function parseTextSize(value: string | null | undefined): TextSize {
  return value === 'large' || value === 'xlarge' ? value : 'normal';
}

export function readTextSize(storage: Pick<Storage, 'getItem'> = localStorage): TextSize {
  try {
    return parseTextSize(storage.getItem(TEXT_SIZE_KEY));
  } catch {
    return 'normal';
  }
}

/** Stores the size (normal removes the key) and applies it to the element. */
export function saveTextSize(
  size: TextSize,
  root: { dataset: DOMStringMap } = document.documentElement,
  storage: Pick<Storage, 'setItem' | 'removeItem'> = localStorage,
): void {
  try {
    if (size === 'normal') {
      storage.removeItem(TEXT_SIZE_KEY);
    } else {
      storage.setItem(TEXT_SIZE_KEY, size);
    }
  } catch {
    // Private mode: the size lasts until the app is closed.
  }
  if (size === 'normal') {
    delete root.dataset.textSize;
  } else {
    root.dataset.textSize = size;
  }
}
