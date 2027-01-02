import { Head, Link } from '@inertiajs/react';
import { base, main, panel, Summary, table } from '@/components/import-summary';
import type { Log } from '@/components/import-summary';

type Result = {
    line: number;
    error: string | null;
    skipped: boolean;
    attendance_id: number | null;
};
type RecordRow = {
    id: number;
    student: { full_name: string };
    attendance_date: string;
    check_in_time: string | null;
    check_out_time: string | null;
    status: string;
    is_verified: boolean;
    sync_log_id: number | null;
};
const labels: Record<string, string> = {
    present: 'Hadir',
    late: 'Terlambat',
    excused: 'Izin',
    sick: 'Sakit',
    absent: 'Alpa',
};

export default function Results({
    log,
    records,
}: {
    log: Log & { row_results: Result[] | null };
    records: RecordRow[];
}) {
    const rows = log.row_results ?? [];
    const lines = new Map<number, string[]>();
    for (const row of rows) {
        if (row.attendance_id) {
            const list = lines.get(row.attendance_id) ?? [];
            list.push(String(row.line) + (row.skipped ? ' (dilewati)' : ''));
            lines.set(row.attendance_id, list);
        }
    }
    return (
        <main className={main}>
            <Head title="Hasil impor" />
            <Link className="text-sm underline" href={base}>
                Kembali ke perangkat
            </Link>
            <h1 className="text-2xl font-semibold">Hasil impor #{log.id}</h1>
            <section className={panel}>
                <Summary log={log} detail />
                {records.length > 0 && (
                    <a className="text-sm underline" href="#presensi">
                        Lihat {records.length} presensi terkait
                    </a>
                )}
            </section>
            {log.failed_records > 0 && (
                <section className={panel}>
                    <h2 className="text-lg font-semibold">Baris gagal</h2>
                    <ul className="max-h-72 divide-y overflow-auto text-sm">
                        {rows
                            .filter((r) => r.error)
                            .map((r) => (
                                <li className="py-2" key={r.line}>
                                    Baris {r.line} · {r.error}
                                </li>
                            ))}
                    </ul>
                </section>
            )}
            {records.length > 0 && (
                <section id="presensi" className={panel}>
                    <h2 className="text-lg font-semibold">Presensi terkait</h2>
                    <p className="text-sm text-muted-foreground">
                        Status terkini ·{' '}
                        {records.filter((r) => !r.is_verified).length} menunggu
                        verifikasi petugas
                    </p>
                    <div className="overflow-x-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    {[
                                        'Baris CSV',
                                        'Siswa',
                                        'Tanggal',
                                        'Masuk',
                                        'Pulang',
                                        'Status',
                                        'Verifikasi',
                                        'Impor asal',
                                    ].map((t) => (
                                        <th key={t}>{t}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {records.map((r) => (
                                    <tr key={r.id}>
                                        <td>{lines.get(r.id)?.join(', ')}</td>
                                        <td>{r.student.full_name}</td>
                                        <td className="whitespace-nowrap">
                                            {r.attendance_date.slice(0, 10)}
                                        </td>
                                        <td>
                                            {r.check_in_time?.slice(0, 5) ??
                                                '—'}
                                        </td>
                                        <td>
                                            {r.check_out_time?.slice(0, 5) ??
                                                '—'}
                                        </td>
                                        <td>{labels[r.status]}</td>
                                        <td>
                                            {r.is_verified
                                                ? 'Terverifikasi'
                                                : 'Draf'}
                                        </td>
                                        <td>
                                            {r.sync_log_id ? (
                                                <Link
                                                    className="underline"
                                                    href={
                                                        base +
                                                        '/imports/' +
                                                        r.sync_log_id
                                                    }
                                                >
                                                    #{r.sync_log_id}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            )}
        </main>
    );
}
