const aud = new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD' });
const date = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });

export const money = (value) => aud.format(Number(value) || 0);

export const shortDate = (iso) => (iso ? date.format(new Date(iso)) : '');

export const plural = (count, one, many = `${one}s`) => `${count} ${count === 1 ? one : many}`;

export const initials = (name = '') =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0].toUpperCase())
    .join('') || 'A';

export const firstName = (name = '') => name.split(/\s+/)[0] ?? '';
