import { ArrowUpRight, Clock } from 'lucide-react';
import { href } from '../lib/route';
import { shortDate } from '../lib/format';
import { banners } from '../lib/demoImages';
import { SafeImage } from './SafeImage';

export function ArticleMeta({ article, className = '' }) {
  return (
    <p className={`flex items-center gap-1.5 whitespace-nowrap text-xs text-muted ${className}`}>
      <Clock className="size-3.5 shrink-0 max-[359px]:hidden" aria-hidden="true" />
      {article.readMinutes} min read
      {article.publishedAt ? <span aria-hidden="true">·</span> : null}
      {article.publishedAt ? <time dateTime={article.publishedAt}>{shortDate(article.publishedAt)}</time> : null}
    </p>
  );
}

/** `row`: on phones, a compact row with a small photo; a normal card from tablet up. */
export function ArticleCard({ article, row = false, className = '', style }) {
  return (
    <article className={`group relative flex min-w-0 overflow-hidden rounded-2xl bg-white ring-1 ring-line/70 transition duration-300 hover:-translate-y-0.5 hover:shadow-float anim-fade-up ${row ? 'md:flex-col' : 'flex-col'} ${className}`} style={style}>
      <div className={`relative overflow-hidden bg-sand ${row ? 'w-28 shrink-0 sm:w-44 md:aspect-[16/10] md:w-auto' : 'aspect-[16/10] min-[480px]:max-sm:aspect-[21/9]'}`}>
        <SafeImage src={article.cover} fallback={banners.second} loading="lazy" decoding="async" className={`h-full w-full object-cover transition duration-500 group-hover:scale-105 ${row ? 'absolute inset-0' : ''}`} />
        {article.category ? <span className={`absolute left-3 top-3 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-semibold text-brand-800 ${row ? 'hidden md:block' : ''}`}>{article.category}</span> : null}
      </div>
      <div className="flex min-w-0 flex-1 flex-col p-4">
        {row && article.category ? <p className="mb-1 text-[11px] font-semibold text-brand-700 md:hidden">{article.category}</p> : null}
        <h3 className="line-clamp-2 text-[15px] font-bold leading-snug md:text-base">
          <a href={href('article', article.slug)} className="after:absolute after:inset-0 after:rounded-2xl focus:outline-none">
            {article.title}
          </a>
        </h3>
        <p className={`mt-1.5 line-clamp-2 text-[13px] leading-relaxed text-muted md:text-sm ${row ? 'max-sm:hidden' : ''}`}>{article.excerpt}</p>
        <div className="mt-auto flex items-center justify-between pt-3">
          <ArticleMeta article={article} />
          <ArrowUpRight className={`size-4 shrink-0 text-brand-700 transition group-hover:-translate-y-0.5 group-hover:translate-x-0.5 ${row ? 'max-sm:hidden' : ''}`} aria-hidden="true" />
        </div>
      </div>
    </article>
  );
}

/** Article text: blank lines split paragraphs, "## " starts a heading and "- " a bullet. Rendered as text, never HTML. */
export function ArticleBody({ text }) {
  const blocks = text.replace(/\r\n/g, '\n').split(/\n{2,}/);
  return (
    <div className="space-y-4 text-[15px] leading-[1.75] text-ink/85 md:text-[17px]">
      {blocks.map((block, i) => {
        const lines = block.split('\n').filter((line) => line.trim() !== '');
        if (!lines.length) return null;
        const out = [];
        let list = [];
        let para = [];
        const flush = () => {
          if (para.length) out.push(<p key={`p${out.length}`}>{para.join(' ')}</p>);
          if (list.length) out.push(<ul key={`u${out.length}`} className="list-disc space-y-1.5 pl-5 marker:text-brand-500">{list.map((item, j) => <li key={j}>{item}</li>)}</ul>);
          para = [];
          list = [];
        };
        for (const line of lines) {
          if (line.startsWith('## ')) {
            flush();
            out.push(<h2 key={`h${out.length}`} className="pt-3 text-lg font-bold text-ink md:text-xl">{line.slice(3)}</h2>);
          } else if (/^[-•] /.test(line)) {
            if (para.length) { out.push(<p key={`p${out.length}`}>{para.join(' ')}</p>); para = []; }
            list.push(line.slice(2));
          } else {
            if (list.length) flush();
            para.push(line);
          }
        }
        flush();
        return <div key={i} className="space-y-4">{out}</div>;
      })}
    </div>
  );
}
