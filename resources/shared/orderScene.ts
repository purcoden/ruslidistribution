const escape = (url: string) => url.replace(/[&"<>]/g, (c) => `&#${c.charCodeAt(0)};`);

/**
 * Puts photos of the ordered goods in the places a picture has for them, marked data-item="x y size". With fewer
 * photos than places they come round again, so the picture never stands empty; without photos the drawn shapes stay.
 * Used by the shops and the back office.
 */
export function withPhotos(svg: string, photos: string[]): string {
  const places = svg.split('data-item=').length - 1;
  if (!photos.length || !places) return svg;
  let place = -1;
  return svg.replace(/data-item="(\S+) (\S+) (\S+)">.*?<\/g>/gs, (_, x, y, size) => {
    place += 1;
    const photo = photos[place % photos.length];
    const box = (inset: number) => `x="${+x + inset}" y="${+y + inset}" width="${size - 2 * inset}" height="${size - 2 * inset}"`;
    return `><rect ${box(0)} rx="4" fill="#fff" stroke="var(--op-line)"/><image ${box(1.5)} preserveAspectRatio="xMidYMid slice" href="${escape(photo)}"/></g>`;
  });
}

const KEY = 'order-picture-paused';

/** Whether someone stopped the moving picture in this browser. */
export const isPaused = () => {
  try {
    return localStorage.getItem(KEY) === '1';
  } catch {
    return false;
  }
};

export const setPaused = (paused: boolean) => {
  try {
    localStorage.setItem(KEY, paused ? '1' : '0');
  } catch {
    // Private browsing: it lasts until the page is closed.
  }
};
