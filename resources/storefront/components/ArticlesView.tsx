import React, { useEffect, useState } from 'react';
import { ArrowLeft, BookOpen } from 'lucide-react';
import { ArticleBody } from '../../shared/ArticleBody';
import { api, ApiError } from '../lib/api';
import { useShop } from '../lib/shop';
import { AppView, Article } from '../types/distributor';
import { PageHeader } from './PageHeader';

const day = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', year: 'numeric' });

/** The cover, or one of the shop's own pictures (another for each article) when there is none or its file is gone. */
const Cover: React.FC<{ article: Article; index?: number; className?: string; lazy?: boolean }> = ({ article, index = 0, className = '', lazy = true }) => {
  const pictures = useShop()?.pageImages?.articles ?? [];
  const standIn = pictures[index % Math.max(1, pictures.length)];
  const [failed, setFailed] = useState<string | null>(null);
  const src = article.cover && failed !== article.cover ? article.cover : standIn;
  return src ? <img src={src} alt="" loading={lazy ? 'lazy' : undefined} decoding="async" onError={() => setFailed(article.cover)} className={`object-cover ${className}`} /> : null;
};

const Meta: React.FC<{ article: Article }> = ({ article }) => (
  <p className="text-xs text-[#5D7064]">
    {article.readMinutes} min read
    {article.publishedAt ? <> · <time dateTime={article.publishedAt}>{day.format(new Date(article.publishedAt))}</time></> : null}
  </p>
);

/** `row`: on phones, a compact row with a small photo; a normal card from tablet up. */
const ArticleCard: React.FC<{ article: Article; index: number; row?: boolean }> = ({ article, index, row = false }) => (
  <article className={`group relative flex min-w-0 overflow-hidden rounded-[20px] bg-white shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)] transition-shadow hover:shadow-[0_12px_28px_-6px_rgba(16,42,28,0.14)] focus-within:ring-2 focus-within:ring-[#3D7B1B] ${row ? 'md:flex-col' : 'flex-col'}`}>
    <div className={`relative overflow-hidden bg-[#EAF3DD] ${row ? 'w-28 shrink-0 sm:w-44 md:aspect-[16/10] md:w-auto' : 'aspect-[16/10]'}`}>
      <Cover article={article} index={index} className={`h-full w-full transition-transform duration-500 group-hover:scale-105 ${row ? 'absolute inset-0' : ''}`} />
    </div>
    <div className="flex min-w-0 flex-1 flex-col p-4">
      {article.category ? <p className="mb-1 text-xs font-semibold text-[#3D7B1B]">{article.category}</p> : null}
      <h3 className="font-display text-[15px] font-bold leading-snug text-[#102A1C] line-clamp-2 md:text-base">
        <a href={`#article/${article.slug}`} className="after:absolute after:inset-0 focus:outline-none">{article.title}</a>
      </h3>
      <p className={`mt-1.5 text-[13px] leading-relaxed text-[#5D7064] line-clamp-2 md:text-sm ${row ? 'max-sm:hidden' : ''}`}>{article.excerpt}</p>
      <div className="mt-auto pt-3"><Meta article={article} /></div>
    </div>
  </article>
);

/** The latest guides on the home page. */
export const JournalSection: React.FC<{ articles: Article[] }> = ({ articles }) =>
  articles.length ? (
    <section aria-labelledby="journal" className="space-y-3">
      <div className="flex items-center justify-between gap-2">
        <div>
          <h2 id="journal" className="font-display text-base font-bold text-[#102A1C] sm:text-lg">From our journal</h2>
          <p className="text-xs text-[#5D7064]">Recipes and kitchen tips from our team</p>
        </div>
        <a href="#articles" className="whitespace-nowrap text-xs font-semibold text-[#3D7B1B] hover:underline">All articles →</a>
      </div>
      <div className="grid gap-3 sm:gap-4 md:grid-cols-2 lg:grid-cols-4">
        {articles.map((article, i) => <ArticleCard key={article.slug} article={article} index={i} row={i > 0} />)}
      </div>
    </section>
  ) : null;

const Notice: React.FC<{ title: string; message: string; children?: React.ReactNode }> = ({ title, message, children }) => (
  <div className="mx-auto max-w-xl space-y-3 rounded-[24px] bg-white p-10 text-center shadow-[0_8px_24px_-6px_rgba(16,42,28,0.08)]">
    <BookOpen className="mx-auto h-8 w-8 text-[#3D7B1B]" aria-hidden="true" />
    <h2 className="font-display text-lg font-bold text-[#102A1C]">{title}</h2>
    <p className="text-sm text-[#5D7064]">{message}</p>
    {children}
  </div>
);

const Loading: React.FC<{ label: string }> = ({ label }) => (
  <div className="grid min-h-[40vh] place-items-center" role="status">
    <div className="h-8 w-8 animate-spin rounded-full border-2 border-[#3D7B1B] border-t-transparent" aria-hidden="true" />
    <span className="sr-only">{label}</span>
  </div>
);

function useArticles() {
  const [articles, setArticles] = useState<Article[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    api<{ articles: Article[] }>('/articles', { signal: controller.signal })
      .then((data) => setArticles(data.articles))
      .catch((e: Error) => controller.signal.aborted || setError(e.message));
    return () => controller.abort();
  }, []);
  return { articles, error };
}

interface ViewProps {
  onNavigate: (view: AppView) => void;
}

export const ArticlesView: React.FC<ViewProps> = ({ onNavigate }) => {
  const { articles, error } = useArticles();
  return (
    <>
      <PageHeader page="articles" eyebrow="Journal" title="Recipes and Kitchen Tips" subtitle="Ideas for cooking, storing and sharing good food." onBack={() => onNavigate('home')} backLabel="Back to home" />
      <div className="mx-auto max-w-[1380px] px-4 pb-24 pt-5 sm:px-6 md:py-10">
        {error ? (
          <Notice title="The articles didn’t load" message={error}>
            <button type="button" onClick={() => window.location.reload()} className="min-h-11 text-sm font-semibold text-[#3D7B1B] hover:underline">Try again</button>
          </Notice>
        ) : !articles ? (
          <Loading label="Loading articles" />
        ) : articles.length ? (
          <div className="grid gap-4 sm:grid-cols-2 md:gap-5 lg:grid-cols-4">
            {articles.map((article, i) => <ArticleCard key={article.slug} article={article} index={i} />)}
          </div>
        ) : (
          <Notice title="No articles yet" message="Our first guides are on their way." />
        )}
      </div>
    </>
  );
};

export const ArticleView: React.FC<ViewProps & { slug: string | null }> = ({ slug, onNavigate }) => {
  const { articles } = useArticles();
  const [article, setArticle] = useState<(Article & { body: string }) | null>(null);
  const [error, setError] = useState<{ title: string; message: string } | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setArticle(null);
    setError(null);
    api<{ article: Article & { body: string } }>(`/articles/${encodeURIComponent(slug ?? '')}`, { signal: controller.signal })
      .then((data) => setArticle(data.article))
      .catch((e: ApiError) => {
        if (controller.signal.aborted) return;
        setError(e.status === 404 ? { title: 'Article not found', message: 'It may have been moved or taken down.' } : { title: 'The article didn’t load', message: e.message });
      });
    return () => controller.abort();
  }, [slug]);

  const index = (item: Article) => Math.max(0, articles?.findIndex((a) => a.slug === item.slug) ?? 0);
  const more = (articles ?? []).filter((a) => a.slug !== slug).slice(0, 3);

  return (
    <div className="mx-auto max-w-[1380px] px-4 pb-24 pt-4 sm:px-6 md:py-8">
      <div className="mx-auto max-w-3xl">
        <a href="#articles" className="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-[#3D7B1B] hover:underline">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" /> All articles
        </a>
      </div>
      {error ? (
        <Notice {...error} />
      ) : !article ? (
        <Loading label="Loading the article" />
      ) : (
        <article className="mx-auto max-w-3xl">
          <Cover article={article} index={index(article)} lazy={false} className="mt-1 aspect-[16/10] w-full rounded-[20px] md:aspect-[2/1] md:rounded-[24px]" />
          {article.category ? <p className="mt-6 text-sm font-semibold text-[#3D7B1B]">{article.category}</p> : null}
          <h1 className="mt-1 font-display text-2xl font-bold leading-tight text-[#0B3E1D] md:text-4xl">{article.title}</h1>
          <div className="mt-2.5"><Meta article={article} /></div>
          <p className="mt-5 text-[17px] font-medium leading-relaxed text-[#102A1C] md:text-lg">{article.excerpt}</p>
          <ArticleBody text={article.body} className="mt-5 text-[#32523F]" headingClass="font-display text-[#0B3E1D]" bulletClass="marker:text-[#8DBA18]" />
          <div className="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-[#E2DFD5] pt-6">
            <p className="font-display font-bold text-[#0B3E1D]">Cooking something tonight?</p>
            <button type="button" onClick={() => onNavigate('categories')} className="min-h-11 rounded-full bg-[#3D7B1B] px-5 text-sm font-semibold text-white transition-colors hover:bg-[#2E6113]">Browse products</button>
          </div>
        </article>
      )}
      {more.length ? (
        <section aria-labelledby="more-articles" className="mt-12 space-y-4">
          <h2 id="more-articles" className="font-display text-lg font-bold text-[#102A1C] md:text-xl">Keep reading</h2>
          <div className="grid gap-3 sm:gap-4 md:grid-cols-3">
            {more.map((a) => <ArticleCard key={a.slug} article={a} index={index(a)} row />)}
          </div>
        </section>
      ) : null}
    </div>
  );
};
