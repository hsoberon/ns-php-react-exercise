import React, { useCallback, useEffect, useMemo, useState } from 'react';

type SortOrder = 'asc' | 'desc';

interface Tag {
  id: number;
  name: string;
}

interface Category {
  id: number;
  name: string;
}

interface TransactionGridItem {
  id: number;
  description: string;
  amount: number;
  category_id: number;
  user_id: number;
  date: string;
  category: Category | null;
  tags: Tag[];
}

interface TransactionGridResponse {
  items: TransactionGridItem[];
  total: number;
}

const DEFAULT_PAGE_SIZE = 10;

function formatCurrency(amount: number): string {
  return new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount);
}


function SortIndicator({ active, order }: { active: boolean; order: SortOrder }) {
  if (!active) return null;
  return <span className="ml-1 text-gray-400">{order === 'asc' ? '▲' : '▼'}</span>;
}

const TransactionGrid: React.FC = () => {
  type ImportMetaWithEnv = ImportMeta & { env: { VITE_BACKEND_URL: string } };
  const backendUrl = (import.meta as ImportMetaWithEnv).env.VITE_BACKEND_URL;

  const [items, setItems] = useState<TransactionGridItem[]>([]);
  const [total, setTotal] = useState<number>(0);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  const [page, setPage] = useState<number>(1);
  const [size] = useState<number>(DEFAULT_PAGE_SIZE);
  const [sortBy, setSortBy] = useState<string>('id');
  const [sortOrder, setSortOrder] = useState<SortOrder>('asc');

  const totalPages = useMemo(() => Math.max(1, Math.ceil(total / size)), [total, size]);

  const fetchGrid = useCallback(
    async (opts: { page: number; sortBy: string; sortOrder: SortOrder }) => {
      const controller = new AbortController();
      try {
        setLoading(true);
        setError(null);

        const qs = new URLSearchParams({
          page: String(opts.page),
          size: String(size),
          sort_by: opts.sortBy,
          sort_order: opts.sortOrder,
        });

        const response = await fetch(`${backendUrl}/api/v1/transactions/grid?${qs.toString()}`, {
          signal: controller.signal,
        });
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data: TransactionGridResponse = await response.json();
        setItems(Array.isArray(data.items) ? data.items : []);
        setTotal(typeof data.total === 'number' ? data.total : 0);
      } catch (e: unknown) {
        if (e instanceof DOMException && e.name === 'AbortError') return;
        setError(e instanceof Error ? e.message : 'An error occurred');
      } finally {
        setLoading(false);
      }

      return () => controller.abort();
    },
    [backendUrl, size],
  );

  useEffect(() => {
    void fetchGrid({ page, sortBy, sortOrder });
  }, [fetchGrid, page, sortBy, sortOrder]);

  const handleSort = useCallback(
    (nextSortBy: string) => {
      setPage(1);
      if (nextSortBy === sortBy) {
        setSortOrder(prev => (prev === 'asc' ? 'desc' : 'asc'));
      } else {
        setSortBy(nextSortBy);
        setSortOrder('asc');
      }
    },
    [sortBy],
  );

  const canGoPrev = page > 1;
  const canGoNext = page < totalPages;

  if (loading) {
    return <div className="text-gray-700">Loading transactions...</div>;
  }

  if (error) {
    return <div className="text-red-500">Error: {error}</div>;
  }

  return (
    <div className="bg-white shadow overflow-hidden sm:rounded-lg mt-8">
      <div className="px-4 py-5 sm:px-6 flex items-center justify-between gap-3">
        <h3 className="text-lg leading-6 font-medium text-gray-900">Recent Transactions</h3>
        <div className="text-sm text-gray-500">
          Page {page} of {totalPages} • Total {total}
        </div>
      </div>

      <div className="border-t border-gray-200">
        <table className="min-w-full divide-y divide-gray-200">
          <thead className="bg-gray-50">
            <tr>
              <th
                scope="col"
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-[15%] cursor-pointer select-none"
                onClick={() => handleSort('date')}
              >
                Date
                <SortIndicator active={sortBy === 'date'} order={sortOrder} />
              </th>
              <th
                scope="col"
                className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-[35%] cursor-pointer select-none"
                onClick={() => handleSort('description')}
              >
                Description
                <SortIndicator active={sortBy === 'description'} order={sortOrder} />
              </th>
              <th
                scope="col"
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-[15%] cursor-pointer select-none"
                onClick={() => handleSort('amount')}
              >
                Amount
                <SortIndicator active={sortBy === 'amount'} order={sortOrder} />
              </th>
              <th
                scope="col"
                className="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-[15%] cursor-pointer select-none"
                onClick={() => handleSort('category_name')}
              >
                Category
                <SortIndicator active={sortBy === 'category_name'} order={sortOrder} />
              </th>
              <th scope="col" className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-[20%]">
                Tags
              </th>
            </tr>
          </thead>

          <tbody className="bg-white divide-y divide-gray-200">
            {items.map((t, index) => (
              <tr key={t.id} className={index % 2 === 0 ? 'bg-gray-50' : 'bg-white'}>
                <td className="px-6 py-4 whitespace-nowrap text-center text-sm text-gray-500">
                  {new Date(t.date).toLocaleDateString()}
                </td>
                <td className="px-6 py-4 whitespace-nowrap text-left text-sm font-medium text-gray-900">{t.description}</td>
                <td className="px-6 py-4 whitespace-nowrap text-center text-sm text-gray-900">{formatCurrency(t.amount)}</td>
                <td className="px-6 py-4 whitespace-nowrap text-center text-sm text-gray-500">{t.category?.name ?? '—'}</td>
                <td className="px-6 py-4 whitespace-nowrap text-left text-sm text-gray-900">
                  <div className="flex flex-wrap gap-1">
                    {(t.tags ?? []).length > 0 ? (
                      t.tags.map(tag => (
                        <span
                          key={tag.id}
                          className="inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-200"
                        >
                          {tag.name}
                        </span>
                      ))
                    ) : (
                      <span className="text-gray-400">—</span>
                    )}
                  </div>
                </td>
              </tr>
            ))}

            {items.length === 0 && (
              <tr>
                <td colSpan={5} className="px-6 py-6 text-center text-gray-500">
                  No transactions found.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="border-t border-gray-200 px-4 py-3 sm:px-6 flex items-center justify-between">
        <button
          type="button"
          className="inline-flex items-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
          onClick={() => setPage(p => Math.max(1, p - 1))}
          disabled={!canGoPrev}
        >
          Previous
        </button>
        <button
          type="button"
          className="inline-flex items-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
          onClick={() => setPage(p => Math.min(totalPages, p + 1))}
          disabled={!canGoNext}
        >
          Next
        </button>
      </div>
    </div>
  );
};

export default React.memo(TransactionGrid);

