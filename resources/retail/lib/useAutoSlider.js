import { useCallback, useEffect, useRef, useState } from 'react';

const EVERY = 4500;
const AFTER_TOUCH = 8000;

const stepOf = (el) => (el.children[1]?.offsetLeft ?? 0) - el.children[0].offsetLeft;

/**
 * Moves a scrolling list one card at a time, round and round. While `loop` is true the caller renders the cards
 * twice, so the end runs into the start. It stays off when every card already fits, waits while someone hovers,
 * tabs into or touches the list, and starts paused for people who prefer less motion.
 */
export function useAutoSlider(rail, count, blocked = false) {
  const [loop, setLoop] = useState(false);
  const [playing, setPlaying] = useState(() => !window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const hold = useRef({ hover: false, until: 0, visible: false });

  useEffect(() => {
    const el = rail.current;
    if (!el || count < 2) {
      setLoop(false);
      return undefined;
    }
    const measure = () => {
      const last = el.children[count - 1];
      const style = getComputedStyle(el);
      const room = el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
      setLoop(last.offsetLeft + last.offsetWidth - el.children[0].offsetLeft >= room - 2);
    };
    measure();
    const resize = new ResizeObserver(measure);
    resize.observe(el);
    const view = new IntersectionObserver(([entry]) => { hold.current.visible = entry.isIntersecting; }, { threshold: 0.4 });
    view.observe(el);
    const enter = (e) => { if (e.pointerType === 'mouse') hold.current.hover = true; };
    const leave = () => { hold.current.hover = false; };
    const touch = () => { hold.current.until = Date.now() + AFTER_TOUCH; };
    el.addEventListener('pointerenter', enter);
    el.addEventListener('pointerleave', leave);
    el.addEventListener('touchstart', touch, { passive: true });
    el.addEventListener('touchend', touch, { passive: true });
    return () => {
      resize.disconnect();
      view.disconnect();
      el.removeEventListener('pointerenter', enter);
      el.removeEventListener('pointerleave', leave);
      el.removeEventListener('touchstart', touch);
      el.removeEventListener('touchend', touch);
    };
  }, [rail, count]);

  const move = useCallback((dir) => {
    const el = rail.current;
    if (!el || el.children.length <= count) return;
    const step = stepOf(el);
    const span = step * count;
    let index = Math.round(el.scrollLeft / step);
    // The second set looks the same as the first, so jumping between them doesn't show.
    if (dir > 0 && index >= count) {
      el.scrollTo({ left: el.scrollLeft - span, behavior: 'instant' });
      index -= count;
    } else if (dir < 0 && index <= 0) {
      el.scrollTo({ left: el.scrollLeft + span, behavior: 'instant' });
      index += count;
    }
    el.scrollTo({ left: (index + dir) * step, behavior: 'smooth' });
  }, [rail, count]);

  useEffect(() => {
    if (!loop || !playing || blocked) return undefined;
    const timer = setInterval(() => {
      const { hover, until, visible } = hold.current;
      if (hover || !visible || document.hidden || Date.now() < until || rail.current?.querySelector(':focus-visible')) return;
      move(1);
    }, EVERY);
    return () => clearInterval(timer);
  }, [rail, loop, playing, blocked, move]);

  return { loop, playing, toggle: () => setPlaying((v) => !v), move };
}
