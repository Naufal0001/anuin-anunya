import { Head, Link, useForm } from '@inertiajs/react';
import { main, panel } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
type Props = {
    room: { id: number; name: string };
    period: string;
    student: { full_name: string; student_number: string };
    id: number;
    preview: {
        date: string;
        arrival: string;
        schedule: { time: string; cutoff: string } | null;
        minutes?: number;
        counts?: Record<string, number>;
        category?: {
            name: string;
            code: string;
            default_action: string | null;
            notify_parent: boolean;
            min_late_minutes: number | null;
            max_late_minutes: number | null;
            min_frequency_in_period: number | null;
            frequency_period_days: number | null;
        };
        version?: string;
        error?: string;
    };
};
export default function Tardiness({
    room,
    period,
    student,
    id,
    preview: p,
}: Props) {
    const form = useForm({ reason: '', follow_up_action: '', version: '' });
    const c = p.category;
    return (
        <main className={main}>
            <Head title="Catat keterlambatan" />
            <Link
                className="text-sm underline"
                href={`/classes/${room.id}/pending-tardiness`}
            >
                Kembali ke antrean
            </Link>
            <header>
                <h1 className="text-2xl font-semibold">
                    {student.full_name} · {student.student_number}
                </h1>
                <p>
                    {room.name} · {period} · {p.date}
                </p>
            </header>
            <div className="grid gap-6 md:grid-cols-2">
                <section className={panel}>
                    <h2 className="font-semibold">Dasar klasifikasi</h2>
                    <dl className="grid grid-cols-2 gap-3 text-sm">
                        <dt>Jadwal masuk</dt>
                        <dd>{p.schedule?.time ?? '—'} WIB</dd>
                        <dt>Batas masuk</dt>
                        <dd>{p.schedule?.cutoff ?? '—'} WIB</dd>
                        <dt>Waktu datang</dt>
                        <dd>{p.arrival} WIB</dd>
                        <dt>Keterlambatan</dt>
                        <dd>{p.minutes ?? '—'} menit</dd>
                    </dl>
                    {Object.entries(p.counts ?? {}).map(([days, count]) => (
                        <p key={days}>
                            {count} kali dalam {days} hari hingga tanggal
                            presensi
                        </p>
                    ))}
                    {p.error && (
                        <p role="alert" className="text-destructive">
                            {p.error}
                        </p>
                    )}
                    {c && (
                        <div className="space-y-2 rounded-lg bg-muted p-4">
                            <h3 className="font-semibold">
                                {c.code} · {c.name}
                            </h3>
                            {c.min_late_minutes && (
                                <p>
                                    Durasi {c.min_late_minutes}–
                                    {c.max_late_minutes ?? '∞'} menit
                                </p>
                            )}
                            {c.min_frequency_in_period && (
                                <p>
                                    Minimal {c.min_frequency_in_period} kali
                                    dalam {c.frequency_period_days} hari
                                </p>
                            )}
                            <p>
                                Saran tindakan ·{' '}
                                {c.default_action || 'Belum ada saran'}
                            </p>
                            <p>
                                {c.notify_parent
                                    ? 'Kirim pemberitahuan ke portal wali utama'
                                    : 'Tanpa pemberitahuan wali'}
                            </p>
                        </div>
                    )}
                </section>
                {c && (
                    <form
                        className={panel}
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.transform((data) => ({
                                ...data,
                                version: p.version,
                            }));
                            form.post(`/classes/${room.id}/tardiness/${id}`);
                        }}
                    >
                        <h2 className="font-semibold">Catatan pembinaan</h2>
                        <label className="block">
                            Alasan keterlambatan
                            <textarea
                                required
                                maxLength={2000}
                                className="mt-2 block w-full rounded-md border p-3"
                                rows={4}
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                            />
                        </label>
                        <label className="block">
                            Tindak lanjut (opsional)
                            <textarea
                                maxLength={2000}
                                className="mt-2 block w-full rounded-md border p-3"
                                rows={3}
                                value={form.data.follow_up_action}
                                onChange={(e) =>
                                    form.setData(
                                        'follow_up_action',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        {Object.values(form.errors).map((error) => (
                            <p
                                key={error}
                                role="alert"
                                className="text-destructive"
                            >
                                {error}
                            </p>
                        ))}
                        <Button disabled={form.processing}>
                            Konfirmasi dan simpan
                        </Button>
                    </form>
                )}
            </div>
        </main>
    );
}
