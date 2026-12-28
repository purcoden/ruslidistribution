import React from 'react';

interface ArticleBodyProps {
  text: string;
  className?: string;
  headingClass?: string;
  bulletClass?: string;
}

/** Article text: blank lines split paragraphs, "## " starts a heading and "- " a bullet. Rendered as text, never HTML. */
export const ArticleBody: React.FC<ArticleBodyProps> = ({ text, className = '', headingClass = '', bulletClass = '' }) => {
  const out: React.ReactNode[] = [];
  let bullets: string[] = [];
  let lines: string[] = [];
  const flush = () => {
    if (lines.length) out.push(<p key={out.length}>{lines.join(' ')}</p>);
    if (bullets.length) {
      out.push(
        <ul key={out.length} className={`list-disc space-y-1.5 pl-5 ${bulletClass}`}>
          {bullets.map((item, i) => <li key={i}>{item}</li>)}
        </ul>
      );
    }
    lines = [];
    bullets = [];
  };

  for (const line of text.split(/\r?\n/)) {
    if (line.trim() === '') {
      flush();
    } else if (line.startsWith('## ')) {
      flush();
      out.push(<h2 key={out.length} className={`pt-3 text-lg font-bold md:text-xl ${headingClass}`}>{line.slice(3)}</h2>);
    } else if (/^[-•] /.test(line)) {
      if (lines.length) flush();
      bullets.push(line.slice(2));
    } else {
      if (bullets.length) flush();
      lines.push(line);
    }
  }
  flush();

  return <div className={`space-y-4 text-[15px] leading-[1.75] md:text-[17px] ${className}`}>{out}</div>;
};
