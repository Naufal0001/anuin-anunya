import { Head, Link, router } from '@inertiajs/react';
import { ArrowUpRight, RefreshCw } from 'lucide-react';
import { useState, type ComponentProps } from 'react';
import DashboardLinks from '@/components/dashboard-links';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { labels } from '@/lib/attendance';

type Option = { id: number; name: string };
type Counts = Record<string, number>;
type Row = {
    id?: number;
    class_id: number;
    day: string;
    full_name: string;
    student_number: string;
    status?: string;
    late_duration_minutes?: number;
};
type Summary = {
    totals: Counts;
    days: Record<string, Counts>;
    work: Record<number, Counts>;
    metric: string | null;
    details: {
        data: Row[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
};
type Props = ComponentProps<typeof DashboardLinks> & {
    years: Option[];
    year: number | null;
    rooms: Option[];
    room: number;
    start: string;
    end: string;
    from: string | null;
    to: string | null;
    updated: string;
    summary: Summary | null;
    errors: Record<string, string>;
};
const names: Record<string, string> = {
    ...labels,
    attended: 'Hadir total',
    notes: 'Catatan keterlambatan',
    cases: 'Pelanggaran',
    open: 'Kasus terbuka',
    missing: 'Belum tercatat',
    draft: 'Draf',
    pending: 'Perlu catatan terlambat',
};
const states: Record<string, string> = {
    ...labels,
    recorded: 'Tercatat',
    under_guidance: 'Dalam pembinaan',
    resolved: 'Selesai',
};
const select = 'block h-9 w-full rounded-md border bg-background px-2 text-sm';
const jobs = ['missing', 'draft', 'pending'];
const shortDate = (date: string) => date.split('-').reverse().join('/');
const unit = (key: string) =>
    ['cases', 'open'].includes(key)
        ? 'kasus'
        : key === 'notes'
          ? 'catatan'
          : 'hari-siswa';

function Trend({ days, totals }: Summary) {
    const keys = Object.keys(totals);
    const [key, setKey] = useState(keys[0]);
    const entries = Object.entries(days);
    const max = Math.max(1, ...entries.map(([, counts]) => counts[key]));
    return (
        <section className={panel}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-semibold">Tren harian</h2>
                <select
                    aria-label="Indikator grafik"
                    className={select + ' sm:w-auto'}
                    value={key}
                    onChange={(e) => setKey(e.target.value)}
                >
                    {keys.map((k) => (
                        <option value={k} key={k}>
                            {names[k]} ({unit(k)})
                        </option>
                    ))}
                </select>
            </div>
            <div className="max-h-96 overflow-auto">
                <table className={table + ' whitespace-nowrap tabular-nums'}>
                    <thead className="sticky top-0">
                        <tr>
                            <th>Tanggal</th>
                            <th className="min-w-48">{names[key]}</th>
                            {keys
                                .filter((k) => k !== key)
                                .map((k) => (
                                    <th key={k}>{names[k]}</th>
                                ))}
                        </tr>
                    </thead>
                    <tbody>
                        {entries.map(([date, counts]) => (
                            <tr key={date}>
                                <td>{shortDate(date)}</td>
                                {Object.values(counts).some(Boolean) ? (
                                    <>
                                        <td>
                                            <div className="flex items-center gap-2">
                                                <span className="w-10">
                                                    {counts[key]}
                                                </span>
                                                <div className="flex-1 rounded bg-muted">
                                                    <div
                                                        className="h-3 rounded bg-teal-600"
                                                        style={{
                                                            width:
                                                                (100 *
                                                                    counts[
                                                                        key
                                                                    ]) /
                                                                    max +
                                                                '%',
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        </td>
                                        {keys
                                            .filter((k) => k !== key)
                                            .map((k) => (
                                                <td key={k}>{counts[k]}</td>
                                            ))}
                                    </>
                                ) : (
                                    <td
                                        colSpan={keys.length}
                                        className="text-muted-foreground"
                                    >
                                        Tanpa data
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export default function Dashboard(props: Props) {
    const {
        year,
        years,
        rooms,
        room,
        start,
        end,
        from,
        to,
        updated,
        summary,
        errors,
        tasks,
    } = props;
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [selectedRoom, setSelectedRoom] = useState(room || '');
    const [first, setFirst] = useState(from ?? '');
    const [last, setLast] = useState(to === from ? '' : (to ?? ''));
    const range = from !== to;
    const counts = summary?.totals ?? {};
    const hasResults = Object.entries(counts).some(
        ([k, v]) => !jobs.includes(k) && v > 0,
    );
    const filters = { year, room: room || null, from, to };
    function visit(
        data: Record<string, string | number | null> = {},
        url = '/dashboard',
    ) {
        const fail = () => {
            setFailed(true);
            return false;
        };
        router.get(url, data, {
            onStart: () => {
                setLoading(true);
                setFailed(false);
            },
            onFinish: () => setLoading(false),
            onNetworkError: fail,
            onHttpException: fail,
        });
    }
    function detail(key: string, id = room) {
        visit({ ...filters, room: id || null, metric: key });
    }
    function card(key: string, style = 'bg-card') {
        return (
            <button
                key={key}
                type="button"
                onClick={() => detail(key)}
                className={
                    'group flex cursor-pointer flex-col gap-3 rounded-xl border p-4 text-left transition-shadow hover:shadow-md ' +
                    style
                }
            >
                <span className="flex w-full items-center justify-between gap-1 text-sm font-medium">
                    {names[key]}
                    <ArrowUpRight className="size-4 opacity-60 group-hover:opacity-100" />
                </span>
                <span className="text-3xl font-semibold tabular-nums">
                    {counts[key]}{' '}
                    {range && (
                        <small className="text-xs font-normal">
                            {unit(key)}
                        </small>
                    )}
                </span>
            </button>
        );
    }
    function action(row: Row, metric: string) {
        const base = '/classes/' + row.class_id;
        const can = (...keys: string[]) =>
            tasks.some(
                (t) => t.class_id === row.class_id && keys.includes(t.action),
            );
        if (metric === 'pending' && can('tardiness'))
            return (
                <Link
                    className="underline"
                    href={base + '/tardiness/' + row.id}
                >
                    Catat alasan
                </Link>
            );
        if (['cases', 'open'].includes(metric))
            return can('violation', 'guidance') ? (
                <Link
                    className="underline"
                    href={base + '/violations/' + row.id}
                >
                    Buka kasus
                </Link>
            ) : null;
        if (
            metric !== 'notes' &&
            can('attendance.create', 'attendance.edit', 'attendance.verify')
        )
            return (
                <Link
                    className="underline"
                    href={base + '/attendance?date=' + row.day}
                >
                    Buka presensi
                </Link>
            );
    }
    const metric = summary?.metric;
    const details = summary?.details;
    return (
        <main className={main} aria-busy={loading}>
            <Head title="Dashboard kedisiplinan" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Dashboard kedisiplinan
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Diperbarui {updated} WIB
                    </p>
                </div>
                <Button
                    variant="outline"
                    disabled={loading}
                    onClick={() => visit({}, window.location.href)}
                >
                    <RefreshCw className={loading ? 'animate-spin' : ''} />{' '}
                    {loading ? 'Memuat data…' : 'Muat ulang'}
                </Button>
            </header>
            {year && (
                <form
                    className="grid items-end gap-3 rounded-xl border bg-muted/30 p-4 text-sm sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_1fr_auto]"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit({
                            year,
                            from: first,
                            to: last || first,
                            room: selectedRoom,
                        });
                    }}
                >
                    <label>
                        Semester
                        <select
                            className={select}
                            value={year}
                            onChange={(e) => visit({ year: e.target.value })}
                        >
                            {years.map((y) => (
                                <option key={y.id} value={y.id}>
                                    {y.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Tanggal awal
                        <Input
                            type="date"
                            required
                            min={start}
                            max={end}
                            value={first}
                            onChange={(e) => {
                                setFirst(e.target.value);
                                if (last < e.target.value) setLast('');
                            }}
                        />
                    </label>
                    <label>
                        Sampai (opsional)
                        <Input
                            type="date"
                            min={first || start}
                            max={end}
                            value={last}
                            onChange={(e) => setLast(e.target.value)}
                        />
                    </label>
                    <label>
                        Kelas
                        <select
                            className={select}
                            name="room"
                            value={selectedRoom}
                            onChange={(e) => setSelectedRoom(e.target.value)}
                        >
                            <option value="">Semua kelas</option>
                            {rooms.map((r) => (
                                <option value={r.id} key={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button disabled={loading || start > end}>Terapkan</Button>
                </form>
            )}
            {failed && (
                <p role="alert" className="text-destructive">
                    Gagal memuat dashboard. Periksa koneksi atau akses Anda lalu
                    coba lagi.
                </p>
            )}
            {Object.values(errors).map((e, i) => (
                <p role="alert" key={i} className="text-destructive">
                    {e}
                </p>
            ))}
            {!year ? (
                <p>
                    Belum ada semester. Tambahkan semester untuk melihat
                    dashboard.
                </p>
            ) : !rooms.length ? (
                <p>Belum ada kelas pada semester ini.</p>
            ) : !from ? (
                <p>
                    {start > end
                        ? 'Semester ini belum dimulai. Pilih semester lain.'
                        : 'Hari ini di luar semester ini. Pilih tanggal dalam periode ' +
                          shortDate(start) +
                          ' – ' +
                          shortDate(end) +
                          '.'}
                </p>
            ) : !summary || !Object.keys(counts).length ? (
                <p>
                    Belum ada penugasan untuk melihat data kedisiplinan kelas
                    ini.
                </p>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {shortDate(from)}
                        {range && to ? ' – ' + shortDate(to) : ''} ·{' '}
                        {rooms.find((r) => r.id === room)?.name ??
                            'Semua kelas sesuai izin tiap indikator'}
                    </p>
                    {metric && details && (
                        <section className={panel}>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">
                                    {names[metric]} · {details.total}
                                </h2>
                                <Button
                                    variant="outline"
                                    onClick={() => visit(filters)}
                                >
                                    Tutup rincian
                                </Button>
                            </div>
                            {details.data.length ? (
                                <div className="overflow-x-auto">
                                    <table
                                        className={table + ' whitespace-nowrap'}
                                    >
                                        <thead>
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Kelas</th>
                                                <th>Siswa</th>
                                                <th>Keterangan</th>
                                                <th>Tindak lanjut</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {details.data.map((row) => (
                                                <tr
                                                    key={
                                                        row.id ??
                                                        row.student_number
                                                    }
                                                >
                                                    <td>
                                                        {shortDate(row.day)}
                                                    </td>
                                                    <td>
                                                        {
                                                            rooms.find(
                                                                (r) =>
                                                                    r.id ===
                                                                    row.class_id,
                                                            )?.name
                                                        }
                                                    </td>
                                                    <td>
                                                        {row.full_name} ·{' '}
                                                        {row.student_number}
                                                    </td>
                                                    <td>
                                                        {row.status
                                                            ? (metric ===
                                                              'draft'
                                                                  ? 'Draf · '
                                                                  : '') +
                                                              states[row.status]
                                                            : metric === 'notes'
                                                              ? row.late_duration_minutes +
                                                                ' menit'
                                                              : names[metric]}
                                                    </td>
                                                    <td>
                                                        {action(row, metric) ??
                                                            '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ) : (
                                <p>Tidak ada data untuk indikator ini.</p>
                            )}
                            <div className="flex gap-2">
                                {details.prev_page_url && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            visit({}, details.prev_page_url!)
                                        }
                                    >
                                        Sebelumnya
                                    </Button>
                                )}
                                {details.next_page_url && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            visit({}, details.next_page_url!)
                                        }
                                    >
                                        Berikutnya
                                    </Button>
                                )}
                            </div>
                        </section>
                    )}
                    {!hasResults && (
                        <p className="rounded-xl bg-muted p-4">
                            Belum ada data terverifikasi atau catatan kejadian
                            untuk pilihan ini.
                        </p>
                    )}
                    {'attended' in counts && (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                Presensi terverifikasi
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                {card('attended', 'bg-teal-700 text-white')}
                                {[
                                    'present',
                                    'late',
                                    'excused',
                                    'sick',
                                    'absent',
                                ].map((k) => card(k))}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Hadir total mencakup tepat waktu dan terlambat.
                                {range &&
                                    ' Satu siswa yang hadir dua hari dihitung sebagai dua hari-siswa.'}
                            </p>
                        </section>
                    )}
                    {('notes' in counts || 'cases' in counts) && (
                        <section className="space-y-3">
                            <h2 className="font-semibold">Kejadian tercatat</h2>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {['notes', 'cases', 'open']
                                    .filter((k) => k in counts)
                                    .map((k) => card(k))}
                            </div>
                        </section>
                    )}
                    {!range && jobs.some((k) => k in counts) && (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                Pekerjaan harian · {shortDate(from)}
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-3">
                                {jobs
                                    .filter((k) => k in counts)
                                    .map((k) =>
                                        card(
                                            k,
                                            counts[k]
                                                ? 'bg-amber-500/10'
                                                : 'bg-card',
                                        ),
                                    )}
                            </div>
                            {Object.keys(summary.work).length ? (
                                <ul className="divide-y rounded-xl border px-4">
                                    {rooms
                                        .filter((r) => summary.work[r.id])
                                        .map((r) => (
                                            <li
                                                key={r.id}
                                                className="flex flex-wrap items-center gap-3 py-3 text-sm"
                                            >
                                                <strong>{r.name}</strong>
                                                {Object.entries(
                                                    summary.work[r.id],
                                                ).map(([k, n]) => (
                                                    <button
                                                        key={k}
                                                        className="cursor-pointer underline underline-offset-4"
                                                        onClick={() =>
                                                            detail(k, r.id)
                                                        }
                                                    >
                                                        {names[k]} · {n}
                                                    </button>
                                                ))}
                                            </li>
                                        ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Tidak ada pekerjaan tertunda.
                                </p>
                            )}
                        </section>
                    )}
                    {range && (
                        <p className="text-sm text-muted-foreground">
                            Pilih satu tanggal untuk melihat pekerjaan harian.
                        </p>
                    )}
                    {range && hasResults && <Trend {...summary} />}
                </>
            )}
            <DashboardLinks {...props} />
        </main>
    );
}
