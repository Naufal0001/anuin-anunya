import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import {
    Feedback,
    field,
    groups,
    levels,
    statuses,
    stamp,
    type Category,
    type Student,
    type Case,
} from '@/components/violation';
type Props = {
    room: { id: number; name: string };
    date: string;
    time: string;
    start: string;
    end: string;
    canRecord: boolean;
    submission: string;
    selected: number;
    students: Student[];
    categories: Category[];
    cases: Case[];
};
export default function Violations(props: Props) {
    const { room, cases, canRecord } = props;
    const [filter, set] = useState('');
    const base = '/classes/' + room.id + '/violations';
    const rows = cases.filter((c) => !filter || c.status === filter);
    return (
        <main className={main}>
            <Head title="Pelanggaran" />
            <Link href="/dashboard" className="text-sm underline">
                Dashboard
            </Link>
            <h1 className="text-2xl font-semibold">
                Pelanggaran · {room.name}
            </h1>
            {canRecord && <Recorder key={props.room.id} {...props} />}
            <section className={panel}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">
                        Riwayat kasus ({rows.length})
                    </h2>
                    <select
                        aria-label="Filter status"
                        className="rounded-md border bg-background p-2 text-sm"
                        value={filter}
                        onChange={(e) => set(e.target.value)}
                    >
                        <option value="">Semua status</option>
                        {Object.entries(statuses).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </div>
                {rows.length ? (
                    <div className="overflow-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    <th>Kejadian</th>
                                    <th>Siswa</th>
                                    <th>Jenis</th>
                                    <th>Status</th>
                                    <th />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((c) => (
                                    <tr key={c.id}>
                                        <td>{stamp(c.incident_datetime)}</td>
                                        <td>
                                            {c.student.full_name} ·{' '}
                                            {c.student.student_number}
                                        </td>
                                        <td>{c.violation_category.name}</td>
                                        <td>{statuses[c.status]}</td>
                                        <td>
                                            <Link
                                                className="underline"
                                                href={base + '/' + c.id}
                                            >
                                                Detail
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p>Belum ada kasus untuk pilihan ini.</p>
                )}
            </section>
        </main>
    );
}
function Recorder({
    room,
    students,
    categories,
    selected,
    submission,
    date,
    start,
    end,
    time,
}: Props) {
    const url = '/classes/' + room.id + '/violations';
    const f = useForm({
        submission_id: submission,
        student_id: students.some((s) => s.id === selected)
            ? String(selected)
            : '',
        category_group: '',
        violation_category_id: '',
        revision: 0,
        incident_datetime: date + 'T' + time,
        location: '',
        description: '',
        follow_up_action: '',
        approved_parent_summary: '',
    });
    const d = f.data;
    const student = students.find((s) => s.id === Number(d.student_id));
    const category = categories.find(
        (c) =>
            c.id === Number(d.violation_category_id) &&
            c.revision === d.revision,
    );
    return (
        <form
            className={panel + ' text-sm'}
            onSubmit={(e) => {
                e.preventDefault();
                f.transform((data) => ({
                    ...data,
                    incident_datetime: date + data.incident_datetime.slice(10),
                }));
                if (student && category)
                    f.post(url, { preserveScroll: 'errors' });
            }}
        >
            <h2 className="text-lg font-semibold">Catat pelanggaran</h2>
            <div className="grid gap-4 md:grid-cols-3">
                <label>
                    Tanggal kejadian
                    <input
                        className={field}
                        type="date"
                        min={start}
                        max={end}
                        value={date}
                        onChange={(e) => {
                            if (e.target.value && e.target.validity.valid)
                                router.get(
                                    url,
                                    { date: e.target.value },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                );
                        }}
                    />
                </label>
                <label>
                    Jam (WIB)
                    <input
                        type="time"
                        required
                        className={field}
                        value={d.incident_datetime.slice(11)}
                        onChange={(e) =>
                            f.setData(
                                'incident_datetime',
                                date + 'T' + e.target.value,
                            )
                        }
                    />
                </label>
                <label>
                    Siswa
                    <select
                        required
                        className={field}
                        value={d.student_id}
                        onChange={(e) =>
                            f.setData('student_id', e.target.value)
                        }
                    >
                        <option value="">
                            {students.length
                                ? 'Pilih siswa'
                                : 'Tidak ada siswa aktif'}
                        </option>
                        {students.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.full_name} · {s.student_number}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            {!categories.length && (
                <p>
                    Belum ada jenis aktif. Minta admin menyiapkan kategori
                    pelanggaran.
                </p>
            )}
            <div className="grid gap-4 md:grid-cols-3">
                <label>
                    Kelompok
                    <select
                        className={field}
                        required
                        value={d.category_group}
                        onChange={(e) =>
                            f.setData({
                                ...d,
                                category_group: e.target.value,
                                violation_category_id: '',
                                revision: 0,
                            })
                        }
                    >
                        <option value="">Pilih kelompok</option>
                        {Object.entries(groups).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Jenis
                    <select
                        className={field}
                        required
                        value={category?.id ?? ''}
                        onChange={(e) =>
                            f.setData({
                                ...d,
                                violation_category_id: e.target.value,
                                revision:
                                    categories.find(
                                        (c) => c.id === Number(e.target.value),
                                    )?.revision ?? 0,
                            })
                        }
                    >
                        <option value="">Pilih jenis</option>
                        {categories
                            .filter(
                                (c) => c.category_group === d.category_group,
                            )
                            .map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.code} · {c.name} (
                                    {levels[c.severity_level]})
                                </option>
                            ))}
                    </select>
                </label>
                <label>
                    Lokasi (opsional)
                    <input
                        className={field}
                        maxLength={100}
                        value={d.location}
                        onChange={(e) => f.setData('location', e.target.value)}
                    />
                </label>
            </div>
            {category?.default_sanction && (
                <p className="rounded-md bg-muted p-3">
                    Saran untuk ditinjau petugas · {category.default_sanction}
                </p>
            )}
            <div className="grid gap-4 md:grid-cols-2">
                <label>
                    Kronologi internal
                    <textarea
                        className={field}
                        required
                        rows={4}
                        maxLength={5000}
                        value={d.description}
                        onChange={(e) =>
                            f.setData('description', e.target.value)
                        }
                    />
                </label>
                <label>
                    Tindakan awal internal (opsional)
                    <textarea
                        className={field}
                        rows={4}
                        maxLength={2000}
                        value={d.follow_up_action}
                        onChange={(e) =>
                            f.setData('follow_up_action', e.target.value)
                        }
                    />
                </label>
            </div>
            <label className="block">
                Ringkasan untuk portal wali (opsional)
                <textarea
                    className={field}
                    maxLength={1000}
                    value={d.approved_parent_summary}
                    onChange={(e) =>
                        f.setData('approved_parent_summary', e.target.value)
                    }
                />
            </label>
            {student && category && (
                <div className="rounded-lg bg-muted p-4">
                    <strong>
                        {student.full_name} · {student.student_number} ·{' '}
                        {category.name}
                    </strong>
                    <p>
                        Riwayat terlihat di portal wali.{' '}
                        {category.notify_parent
                            ? 'Pesan juga dikirim jika ada satu wali utama aktif.'
                            : 'Tanpa pesan tambahan.'}
                    </p>
                </div>
            )}
            <Feedback errors={f.errors} />
            <Button disabled={!category || !student || f.processing}>
                Konfirmasi dan simpan
            </Button>
        </form>
    );
}
