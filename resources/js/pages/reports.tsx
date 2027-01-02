import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Download, History } from 'lucide-react';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { field } from '@/components/violation';

type Option = { id: number; name: string };
type Student = Option & { number: string };
type Counts = Record<string, number>;
type Row = Student & { classes: string; history: boolean; counts?: Counts };
type Event = {
    date: string;
    type: string;
    category: string;
    minutes: number | null;
    summary: string | null;
};
type Navigation = {
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Page<T> = Navigation & { data: T[] };
type Props = {
    filters: {
        year: number | null;
        room: number | null;
        student: number | null;
        type: string;
        from: string;
        to: string;
        page: number;
    };
    admin: boolean;
    canReport: boolean;
    canHistory: boolean;
    labels: Record<string, string>;
    types: Record<string, string>;
    years: Option[];
    rooms: Option[];
    students: Student[];
    summary: { totals: Counts; breakdown: Record<string, Counts> } | null;
    rows: Page<Row> | null;
    detail: Row | null;
    timeline: Page<Event> | null;
    errors: Record<string, string>;
    exports: Record<string, string>;
};
function Pager({ page }: { page: Navigation }) {
    return (
        <nav className="flex flex-wrap items-center justify-between gap-3 text-sm">
            <span>
                Halaman {page.current_page} dari {page.last_page}
            </span>
            <div className="flex gap-2">
                {page.prev_page_url && (
                    <Button asChild variant="outline">
                        <Link href={page.prev_page_url}>Sebelumnya</Link>
                    </Button>
                )}
                {page.next_page_url && (
                    <Button asChild variant="outline">
                        <Link href={page.next_page_url}>Berikutnya</Link>
                    </Button>
                )}
            </div>
        </nav>
    );
}
const date = (s: string) => s.split('-').reverse().join('/');
const unit = (key: string) =>
    ['cases', 'recorded', 'under_guidance', 'resolved'].includes(key)
        ? 'kasus'
        : key === 'notes'
          ? 'catatan'
          : key === 'minutes'
            ? 'menit'
            : 'hari-siswa';

export default function Reports({
    filters: f,
    admin,
    canReport,
    canHistory,
    labels,
    types,
    years,
    rooms,
    students,
    summary,
    rows,
    detail,
    timeline,
    errors,
    exports,
}: Props) {
    const period = f.year && (
        <p className="text-sm text-muted-foreground">
            {years.find((y) => y.id === f.year)?.name} · {date(f.from)} –{' '}
            {date(f.to)} ·{' '}
            {rooms.find((r) => r.id === f.room)?.name ??
                (admin ? 'Seluruh sekolah' : 'Semua kelas berizin')}
        </p>
    );
    const columns = Object.keys(summary?.totals ?? {});
    if (detail && timeline)
        return (
            <main className={main}>
                <Head title="Riwayat siswa" />
                <Button asChild variant="outline">
                    <Link href="/reports" data={f}>
                        <ArrowLeft /> Kembali ke {types[f.type]}
                    </Link>
                </Button>
                <header className="space-y-1">
                    <h1 className="text-2xl font-semibold">{detail.name}</h1>
                    <p>
                        NIS {detail.number} · {detail.classes}
                    </p>
                    {period}
                </header>
                <section className={panel}>
                    <h2 className="font-semibold">
                        Linimasa · {timeline.total} kejadian
                    </h2>
                    {!admin && (
                        <p className="text-sm text-muted-foreground">
                            Hanya kejadian di kelas dengan izin riwayat.
                        </p>
                    )}
                    {!timeline.total && (
                        <p>
                            Belum ada kejadian. Kembali untuk mengubah filter.
                        </p>
                    )}
                    <ol className="ml-2 border-l">
                        {timeline.data.map((e, i) => (
                            <li
                                key={i}
                                className="relative space-y-1 pb-6 pl-5"
                            >
                                <span className="absolute top-1.5 -left-1.5 size-3 rounded-full border-2 border-background bg-primary" />
                                <time className="text-sm text-muted-foreground">
                                    {date(e.date.slice(0, 10))} ·{' '}
                                    {e.date.slice(11)} WIB
                                </time>
                                <h3 className="font-medium">
                                    {e.type === 'tardiness'
                                        ? 'Keterlambatan'
                                        : 'Pelanggaran'}{' '}
                                    · {e.category}{' '}
                                    {e.minutes !== null &&
                                        '· ' + e.minutes + ' menit'}
                                </h3>
                                <p className="text-sm wrap-anywhere whitespace-pre-wrap">
                                    Tindak lanjut ·{' '}
                                    {e.summary || 'Belum dicatat'}
                                </p>
                            </li>
                        ))}
                    </ol>
                    <Pager page={timeline} />
                </section>
            </main>
        );
    return (
        <main className={main}>
            <Head title="Laporan dan riwayat" />
            <header className="space-y-1">
                <h1 className="text-2xl font-semibold">Laporan dan riwayat</h1>
                {period}
            </header>
            {!f.year ? (
                <p>Belum ada semester tersedia.</p>
            ) : (
                <>
                    <form
                        className={
                            panel +
                            ' grid items-end gap-3 space-y-0 text-sm sm:grid-cols-2 lg:grid-cols-4'
                        }
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(
                                '/reports',
                                Object.fromEntries(
                                    new FormData(e.currentTarget),
                                ),
                                { preserveState: 'errors' },
                            );
                        }}
                    >
                        <label>
                            Jenis laporan
                            <select
                                className={field}
                                name="type"
                                value={f.type}
                                onChange={(e) =>
                                    router.get(
                                        '/reports',
                                        e.target.value === 'history' ||
                                            f.type === 'history'
                                            ? { type: e.target.value }
                                            : {
                                                  ...f,
                                                  page: 1,
                                                  type: e.target.value,
                                              },
                                    )
                                }
                            >
                                {Object.entries(types)
                                    .filter(([k]) =>
                                        k === 'history'
                                            ? canHistory
                                            : canReport,
                                    )
                                    .map(([k, v]) => (
                                        <option key={k} value={k}>
                                            {v}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <label>
                            Semester
                            <select
                                className={field}
                                name="year"
                                value={f.year}
                                onChange={(e) =>
                                    router.get('/reports', {
                                        year: e.target.value,
                                        type: f.type,
                                    })
                                }
                            >
                                {years.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Tanggal awal
                            <Input
                                type="date"
                                required
                                name="from"
                                defaultValue={f.from}
                                className="mt-1"
                            />
                        </label>
                        <label>
                            Tanggal akhir
                            <Input
                                type="date"
                                required
                                name="to"
                                defaultValue={f.to}
                                className="mt-1"
                            />
                        </label>
                        <label>
                            Kelas
                            <select
                                className={field}
                                name="room"
                                defaultValue={f.room ?? ''}
                                onChange={(e) => {
                                    const data = new FormData(
                                        e.currentTarget.form!,
                                    );
                                    data.delete('student');
                                    router.get(
                                        '/reports',
                                        Object.fromEntries(data),
                                    );
                                }}
                            >
                                <option value="">
                                    {admin
                                        ? 'Seluruh sekolah'
                                        : 'Semua kelas berizin'}
                                </option>
                                {rooms.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="sm:col-span-2">
                            Siswa
                            <select
                                className={field}
                                name="student"
                                defaultValue={f.student ?? ''}
                            >
                                <option value="">Semua siswa</option>
                                {students.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name} · {o.number}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="flex gap-2">
                            <Button type="submit">Tampilkan</Button>
                            <Button asChild variant="outline">
                                <Link href="/reports">Atur ulang</Link>
                            </Button>
                        </div>
                        {Object.values(errors).map((message) => (
                            <p
                                role="alert"
                                className="col-span-full text-destructive"
                                key={message}
                            >
                                {message}
                            </p>
                        ))}
                    </form>
                    {summary && (
                        <section className={panel}>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="font-semibold">
                                    Rekap {types[f.type].toLowerCase()} ·{' '}
                                    {rows?.total} siswa
                                </h2>
                                <div className="flex gap-2">
                                    {Object.entries(exports).map(
                                        ([ext, url]) => (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                key={ext}
                                            >
                                                <a href={url}>
                                                    <Download />
                                                    {ext === 'pdf'
                                                        ? 'PDF'
                                                        : 'Excel'}
                                                </a>
                                            </Button>
                                        ),
                                    )}
                                </div>
                            </div>
                            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                {columns.map((k) => (
                                    <div
                                        className="rounded-lg bg-muted/60 p-3"
                                        key={k}
                                    >
                                        <dt className="text-sm text-muted-foreground">
                                            {labels[k]}
                                        </dt>
                                        <dd className="text-xl font-semibold tabular-nums">
                                            {summary.totals[k]}{' '}
                                            <span className="text-xs font-normal">
                                                {unit(k)}
                                            </span>
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                            {Object.entries(summary.breakdown)
                                .filter(
                                    ([k]) =>
                                        f.type !== 'violations' ||
                                        k !== 'status',
                                )
                                .map(([k, counts]) => (
                                    <div
                                        key={k}
                                        className="flex flex-wrap gap-x-5 gap-y-1 text-sm"
                                    >
                                        <strong>{labels[k]}</strong>
                                        {Object.entries(counts).map(
                                            ([name, n]) => (
                                                <span key={name}>
                                                    {k === 'categories'
                                                        ? name
                                                        : (labels[name] ??
                                                          name)}{' '}
                                                    · {n}
                                                </span>
                                            ),
                                        )}
                                    </div>
                                ))}
                            {!Object.values(summary.totals).some(Boolean) && (
                                <p>
                                    Belum ada catatan untuk filter ini. Coba
                                    ubah periode atau kelas.
                                </p>
                            )}
                        </section>
                    )}
                    {rows && (
                        <section className={panel}>
                            <h2 className="font-semibold">
                                Rincian siswa · {rows.total}
                            </h2>
                            {!rows.data.length ? (
                                <p>
                                    Tidak ada siswa. Ubah filter atau atur ulang
                                    pencarian.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className={table}>
                                        <thead>
                                            <tr>
                                                <th>Siswa dan NIS</th>
                                                <th>Kelas</th>
                                                {columns.map((k) => (
                                                    <th key={k}>{labels[k]}</th>
                                                ))}
                                                {canHistory && <th>Riwayat</th>}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {rows.data.map((r) => (
                                                <tr key={r.id}>
                                                    <td className="min-w-40 font-medium">
                                                        {r.name}
                                                        <div className="text-xs text-muted-foreground">
                                                            {r.number}
                                                        </div>
                                                    </td>
                                                    <td>{r.classes}</td>
                                                    {columns.map((k) => (
                                                        <td
                                                            key={k}
                                                            className={
                                                                k ===
                                                                    'pending' &&
                                                                r.counts?.[k]
                                                                    ? 'font-semibold text-amber-700 dark:text-amber-400'
                                                                    : ''
                                                            }
                                                        >
                                                            {r.counts?.[k]}
                                                        </td>
                                                    ))}
                                                    {canHistory && (
                                                        <td>
                                                            {r.history ? (
                                                                <Link
                                                                    className="inline-flex items-center gap-1 underline"
                                                                    href="/reports"
                                                                    data={{
                                                                        ...f,
                                                                        detail: r.id,
                                                                    }}
                                                                >
                                                                    <History
                                                                        size={
                                                                            15
                                                                        }
                                                                    />
                                                                    Linimasa
                                                                </Link>
                                                            ) : (
                                                                '—'
                                                            )}
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            <Pager page={rows} />
                        </section>
                    )}
                </>
            )}
        </main>
    );
}
