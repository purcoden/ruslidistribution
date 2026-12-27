import { useEffect } from 'react';
import cooking from './order-progress/cooking.svg?raw';
import done from './order-progress/done.svg?raw';
import packing from './order-progress/packing.svg?raw';
import placed from './order-progress/placed.svg?raw';
import preparing from './order-progress/preparing.svg?raw';
import ready from './order-progress/ready.svg?raw';
import way from './order-progress/way.svg?raw';

/** Our own drawings, shared with the back office. */
const SCENES: Record<string, string> = { cooking, done, packing, placed, preparing, ready, way };

export interface OrderProgressData {
  current: string;
  scene: string;
  label: string;
  title: string;
  text: string;
  done: boolean;
  steps: { key: string; label: string; state: 'done' | 'current' | 'next'; at: string | null }[];
}

/** "2:41 pm" today, "Mon 5 Jan, 2:41 pm" on another day. */
function when(iso: string) {
  const date = new Date(iso);
  const time = date.toLocaleTimeString('en-AU', { hour: 'numeric', minute: '2-digit' });
  return date.toDateString() === new Date().toDateString() ? time : `${date.toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short' })}, ${time}`;
}

/** Orders under way, and for a day after they arrived. */
export function isFollowed(progress?: OrderProgressData | null): boolean {
  if (!progress?.done) return Boolean(progress);
  const arrived = progress.steps.at(-1)?.at;
  return Boolean(arrived) && Date.now() - Date.parse(arrived!) < 86_400_000;
}

/** Where an order is: a moving picture of the current step and the steps before and after it. */
export function OrderProgress({ progress, className = '' }: { progress: OrderProgressData; className?: string }) {
  const since = progress.steps.find((s) => s.key === progress.current)?.at;
  return (
    <div className={`op ${className}`}>
      <div className="op-top">
        <div className="op-scene" dangerouslySetInnerHTML={{ __html: SCENES[progress.scene] ?? SCENES.preparing }} />
        <div role="status">
          <p className="op-title">{progress.title}</p>
          <p className="op-text">{progress.text}{since ? ` ${progress.done ? '' : 'Since '}${when(since).replaceAll(' ', '\u00a0')}` : null}</p>
        </div>
      </div>
      <ol className="op-steps" aria-label="Order progress">
        {progress.steps.map((step) => (
          <li key={step.key} className="op-step" data-state={step.state} aria-current={step.state === 'current' ? 'step' : undefined}>
            <span className="op-dot" aria-hidden="true">
              {step.state === 'done' ? <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3.5" strokeLinecap="round" strokeLinejoin="round"><path d="M5 12.500l4.500 4.500L19 7.500" /></svg> : null}
            </span>
            <span className="op-name">{step.label}{step.state === 'done' ? <span className="sr-only"> (done)</span> : null}</span>
            {step.at ? <time className="op-time" dateTime={step.at}>{when(step.at)}</time> : null}
          </li>
        ))}
      </ol>
    </div>
  );
}

/** Looks for news every 20 seconds while an order is under way and the page is on screen. */
export function useOrderUpdates(orders: { progress?: OrderProgressData | null }[] | null, reload: () => Promise<unknown>) {
  const underWay = Boolean(orders?.some((o) => o.progress && !o.progress.done));
  useEffect(() => {
    if (!underWay) return;
    // A failed check is tried again at the next one.
    const check = () => document.visibilityState === 'visible' && void reload().catch(() => undefined);
    const timer = window.setInterval(check, 20_000);
    document.addEventListener('visibilitychange', check);
    return () => {
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', check);
    };
  }, [underWay, reload]);
}
