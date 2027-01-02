import { Head, Link, router } from '@inertiajs/react';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { labels } from '@/lib/attendance';
type Option = { id: number; name: string };
type Props = {
    year: number | null;
    years: Option[];
    room: number;
    rooms: Option[];
    start: string;
    end: string;
    from: string;
    to: string;
    rows: { name: string; totals: Record<string, number> }[];
    errors: Record<string, string>;
};
const style = 'block w-full rounded-md border bg-background p-2';
export default function Recap({
    year,
    years,
    room,
    rooms,
    start,
    end,
    from,
    to,
    rows,
    errors,
}: Props) {
    const totals = Object.fromEntries(
        Object.keys(labels).map((k) => [
            k,
            rows.reduce((n, r) => n + (r.totals[k] ?? 0), 0),
        ]),
    );
    return (
        <main className={main}>
            <Head title="Rekap presensi" />
            <Link className="text-sm underline" href="/dashboard">
                Dashboard
            </Link>
            <h1 className="text-2xl font-semibold">Rekap presensi</h1>
            {!year ? (
                <p>Belum ada semester dengan kelas.</p>
            ) : (
                <section className={panel}>
                    <form
                        key={[year, room, from, to].join('-')}
                        className="flex flex-wrap items-end gap-3 text-sm"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get('/attendance-recap', {
                                year,
                                ...Object.fromEntries(
                                    new FormData(e.currentTarget),
                                ),
                            });
                        }}
                    >
                        <label>
                            Semester
                            <select
                                className={style}
                                value={year}
                                onChange={(e) =>
                                    router.get('/attendance-recap', {
                                        year: e.target.value,
                                    })
                                }
                            >
                                {years.map((y) => (
                                    <option value={y.id} key={y.id}>
                                        {y.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Kelas
                            <select
                                className={style}
                                name="room"
                                defaultValue={room || ''}
                            >
                                <option value="">
                                    Semua kelas dalam akses
                                </option>
                                {rooms.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Dari
                            <Input
                                required
                                type="date"
                                name="from"
                                defaultValue={from}
                                min={start}
                                max={end}
                            />
                        </label>
                        <label>
                            Sampai
                            <Input
                                required
                                type="date"
                                name="to"
                                defaultValue={to}
                                min={start}
                                max={end}
                            />
                        </label>
                        <Button>Tampilkan</Button>
                    </form>
                    {Object.values(errors).map((msg) => (
                        <p key={msg} role="alert" className="text-destructive">
                            {msg}
                        </p>
                    ))}
                    <p className="text-sm text-muted-foreground">
                        Jumlah presensi terverifikasi per siswa per hari ·{' '}
                        {from} hingga {to}
                    </p>
                    <div className="overflow-x-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    <th>Kelas</th>
                                    {Object.values(labels).map((v) => (
                                        <th key={v}>{v}</th>
                                    ))}
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {[...rows, { name: 'Total', totals }].map(
                                    (r, i) => (
                                        <tr
                                            key={i}
                                            className="last:bg-muted last:font-semibold"
                                        >
                                            <td>{r.name}</td>
                                            {Object.keys(labels).map((k) => (
                                                <td key={k}>
                                                    {r.totals[k] ?? 0}
                                                </td>
                                            ))}
                                            <td>
                                                {Object.values(r.totals).reduce(
                                                    (a, b) => a + b,
                                                    0,
                                                )}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </main>
    );
}
