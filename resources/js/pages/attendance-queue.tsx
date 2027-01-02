import { Head, Link } from '@inertiajs/react';
import { main, panel, table } from '@/components/import-summary';
import { labels } from '@/lib/attendance';
type Draft = {
    id: number;
    student_number: string;
    full_name: string;
    attendance_date: string;
    check_in_time: string | null;
    check_out_time: string | null;
    status: string;
};
export default function Queue({
    room,
    roomId,
    pending,
    drafts,
}: {
    room: string;
    roomId: number;
    pending: boolean;
    drafts: {
        data: Draft[];
        total: number;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
}) {
    const title = pending
        ? 'Keterlambatan tanpa catatan'
        : 'Antrean verifikasi presensi';
    return (
        <main className={main}>
            <Head title={title} />
            <Link href="/dashboard" className="text-sm underline">
                Kembali ke dashboard
            </Link>
            <h1 className="text-2xl font-semibold">
                {title} · {room}
            </h1>
            <section className={panel}>
                <p>
                    {drafts.total}{' '}
                    {pending
                        ? 'presensi terlambat perlu dilengkapi catatan pembinaan.'
                        : 'draf menunggu verifikasi. Pilih tanggal untuk meninjau daftar kelas.'}
                </p>
                {drafts.data.length > 0 && (
                    <div className="overflow-x-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    {[
                                        'Tanggal',
                                        'NIS',
                                        'Siswa',
                                        'Masuk (WIB)',
                                        'Pulang (WIB)',
                                        'Status',
                                    ].map((t) => (
                                        <th key={t}>{t}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {drafts.data.map((d) => (
                                    <tr key={d.id}>
                                        <td className="whitespace-nowrap">
                                            {pending ? (
                                                d.attendance_date.slice(0, 10)
                                            ) : (
                                                <Link
                                                    className="underline"
                                                    href={
                                                        '/classes/' +
                                                        roomId +
                                                        '/attendance?date=' +
                                                        d.attendance_date.slice(
                                                            0,
                                                            10,
                                                        )
                                                    }
                                                >
                                                    {d.attendance_date.slice(
                                                        0,
                                                        10,
                                                    )}
                                                </Link>
                                            )}
                                        </td>
                                        <td>{d.student_number}</td>
                                        <td>{d.full_name}</td>
                                        <td>
                                            {d.check_in_time?.slice(0, 5) ??
                                                '—'}
                                        </td>
                                        <td>
                                            {d.check_out_time?.slice(0, 5) ??
                                                '—'}
                                        </td>
                                        <td>{labels[d.status]}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex gap-4 text-sm underline">
                    {drafts.prev_page_url && (
                        <Link href={drafts.prev_page_url}>Sebelumnya</Link>
                    )}
                    {drafts.next_page_url && (
                        <Link href={drafts.next_page_url}>Berikutnya</Link>
                    )}
                </div>
            </section>
        </main>
    );
}
