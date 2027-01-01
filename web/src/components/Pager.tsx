"use client";

export type PageMeta = {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from?: number | null;
  to?: number | null;
};

export function Pager({ meta, onPage }: { meta: PageMeta | null; onPage: (page: number) => void }) {
  if (!meta || meta.total < 1) return null;
  const from = meta.from ?? (meta.current_page - 1) * meta.per_page + 1;
  const to = meta.to ?? Math.min(meta.total, meta.current_page * meta.per_page);

  return (
    <div className="pager">
      <span className="muted">{from}–{to} of {meta.total}</span>
      <div className="row">
        <button className="btn light" type="button" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>Previous</button>
        <span>{meta.current_page} / {meta.last_page}</span>
        <button className="btn light" type="button" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>Next</button>
      </div>
    </div>
  );
}
