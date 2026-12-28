import { useEffect, useMemo, useState } from 'react';
import { ArrowLeft, BookOpen } from 'lucide-react';
import { ArticleBody } from '../../shared/ArticleBody';
import { ArticleCard, ArticleMeta, useArticleStandIn } from '../components/Articles';
import { SafeImage } from '../components/SafeImage';
import { PageHeader } from '../components/PageHeader';
import { EmptyState, PageBar, Spinner } from '../components/ui';
import { api } from '../lib/api';
import { back, go, href } from '../lib/route';
import { brand } from '../lib/brand';

function useArticles() {
  const [state, setState] = useState({ loading: true, articles: [], error: null });
  useEffect(() => {
    const controller = new AbortController();
    api('/articles', { signal: controller.signal })
      .then((data) => setState({ loading: false, articles: data.articles ?? [], error: null }))
      .catch((error) => {
        if (!controller.signal.aborted) setState({ loading: false, articles: [], error: error.message });
      });
    return () => controller.abort();
  }, []);
  return state;
}

export function ArticlesPage({ query }) {
  const { loading, articles, error } = useArticles();
  const topics = useMemo(() => [...new Set(articles.map((a) => a.category).filter(Boolean))], [articles]);
  const topic = topics.includes(query.t) ? query.t : '';
  const list = topic ? articles.filter((a) => a.category === topic) : articles;
  const [lead, ...rest] = list;
  const standIn = useArticleStandIn();

  return (
    <div className="pb-12">
      <PageHeader page="articles" eyebrow="Journal" title="Ideas and guides for your home" barTitle="Articles" subtitle={brand.articlesText} showCart={false} />
      <div className="mx-auto max-w-7xl px-4 md:px-6">
        {topics.length > 1 ? (
          <nav aria-label="Topics" className="no-scrollbar -mx-4 mt-3 flex gap-2 overflow-x-auto px-4 md:mx-0 md:mt-6 md:px-0">
            {['', ...topics].map((t) => (
              <button key={t || 'all'} type="button" onClick={() => go('articles', null, { t })} aria-pressed={topic === t}
                className={`h-10 shrink-0 rounded-full px-4 text-sm font-semibold transition ${topic === t ? 'bg-brand-700 text-white' : 'bg-white text-ink ring-1 ring-line hover:bg-cream'}`}>
                {t || 'All'}
              </button>
            ))}
          </nav>
        ) : null}

        {loading ? (
          <div className="grid place-items-center py-24"><Spinner label="Loading articles" /></div>
        ) : error ? (
          <EmptyState icon={BookOpen} title="Articles didn’t load" message={error} action={<button type="button" onClick={() => window.location.reload()} className="font-semibold text-brand-700">Try again</button>} />
        ) : !lead ? (
          <EmptyState icon={BookOpen} title="No articles yet" message="Our first guides are on their way." action={<a href="#shop" className="font-semibold text-brand-700">{brand.browse}</a>} />
        ) : (
          <>
            <a href={href('article', lead.slug)} className="group mt-4 grid overflow-hidden rounded-[28px] bg-cream ring-1 ring-line/70 md:mt-8 md:grid-cols-2 anim-fade-up">
              <div className="aspect-[16/10] overflow-hidden bg-sand md:aspect-auto md:min-h-[360px]">
                <SafeImage src={lead.cover} fallback={standIn} className="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
              </div>
              <div className="flex flex-col justify-center p-5 md:p-10">
                {lead.category ? <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700">{lead.category}</p> : null}
                <h2 className="mt-2 text-2xl font-bold leading-tight tracking-tight md:text-4xl">{lead.title}</h2>
                <p className="mt-3 text-[15px] leading-relaxed text-muted md:text-base">{lead.excerpt}</p>
                <ArticleMeta article={lead} className="mt-5" />
              </div>
            </a>
            {rest.length ? (
              <div className="mt-5 grid gap-4 sm:grid-cols-2 md:mt-8 md:gap-6 lg:grid-cols-3">
                {rest.map((article, i) => (
                  <ArticleCard key={article.slug} article={article} index={i + 1} style={{ animationDelay: `${i * 50}ms` }} />
                ))}
              </div>
            ) : null}
          </>
        )}
      </div>
    </div>
  );
}

export function ArticlePage({ slug }) {
  const [state, setState] = useState({ loading: true, article: null, error: null });
  const { articles } = useArticles();
  const more = articles.filter((a) => a.slug !== slug).slice(0, 3);
  const standIn = useArticleStandIn(Math.max(0, articles.findIndex((a) => a.slug === slug)));

  useEffect(() => {
    const controller = new AbortController();
    setState({ loading: true, article: null, error: null });
    api(`/articles/${encodeURIComponent(slug ?? '')}`, { signal: controller.signal })
      .then((data) => {
        setState({ loading: false, article: data.article, error: null });
      })
      .catch((error) => {
        if (!controller.signal.aborted) setState({ loading: false, article: null, error: error.status === 404 ? 'missing' : error.message });
      });
    window.scrollTo(0, 0);
    return () => controller.abort();
  }, [slug]);

  const { loading, article, error } = state;
  if (loading) return <div className="grid min-h-[60vh] place-items-center"><Spinner label="Loading the article" /></div>;
  if (!article) {
    return (
      <div className="pb-12">
        <PageBar title="Article" fallback="articles" showCart={false} />
        <EmptyState icon={BookOpen} title={error === 'missing' ? 'Article not found' : 'The article didn’t load'} message={error === 'missing' ? 'It may have been moved or taken down.' : error} action={<a href="#articles" className="font-semibold text-brand-700">See all articles</a>} />
      </div>
    );
  }

  return (
    <article className="pb-14">
      <div className="relative md:mx-auto md:mt-8 md:max-w-5xl md:px-6">
        <SafeImage src={article.cover} fallback={standIn} className="aspect-[4/3] w-full object-cover md:aspect-[21/9] md:rounded-[28px]" />
        <button type="button" onClick={() => back('articles')} aria-label="Back" className="absolute left-4 top-[max(env(safe-area-inset-top),16px)] grid size-11 place-items-center rounded-full bg-white/95 text-ink shadow-sm md:hidden">
          <ArrowLeft className="size-5" aria-hidden="true" />
        </button>
      </div>
      <div className="relative -mt-7 rounded-t-[28px] bg-white px-5 pt-7 md:mx-auto md:mt-0 md:max-w-3xl md:rounded-none md:px-6 md:pt-10">
        <a href="#articles" className="hidden items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-900 md:inline-flex">
          <ArrowLeft className="size-4" aria-hidden="true" /> All articles
        </a>
        {article.category ? <p className="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700 md:mt-6">{article.category}</p> : null}
        <h1 className="mt-2 text-[26px] font-bold leading-tight tracking-tight md:text-[42px]">{article.title}</h1>
        <ArticleMeta article={article} className="mt-3" />
        <p className="mt-6 border-l-4 border-brand-200 pl-4 text-[17px] leading-relaxed text-ink md:text-lg">{article.excerpt}</p>
        <div className="mt-6">
          <ArticleBody text={article.body} className="text-ink/85" headingClass="text-ink" bulletClass="marker:text-brand-500" />
        </div>
        <div className="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-brand-50 p-5 md:p-6">
          <div>
            <p className="font-bold">{brand.findText}</p>
            <p className="text-sm text-muted">Browse the range or ask our team for help.</p>
          </div>
          <div className="flex gap-2">
            <a href="#shop" className="inline-flex h-11 items-center rounded-xl bg-brand-700 px-5 text-sm font-semibold text-white hover:bg-brand-800">Shop now</a>
            <a href="#contact" className="inline-flex h-11 items-center rounded-xl bg-white px-5 text-sm font-semibold text-ink ring-1 ring-line hover:bg-cream">Ask us</a>
          </div>
        </div>
      </div>
      {more.length ? (
        <section aria-labelledby="more-articles" className="mx-auto mt-12 max-w-7xl px-4 md:mt-16 md:px-6">
          <h2 id="more-articles" className="mb-4 text-lg font-bold tracking-tight md:text-2xl">Keep reading</h2>
          <div className="grid gap-4 sm:grid-cols-2 md:gap-6 lg:grid-cols-3">
            {more.map((a) => <ArticleCard key={a.slug} article={a} index={articles.indexOf(a)} />)}
          </div>
        </section>
      ) : null}
    </article>
  );
}
