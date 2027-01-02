import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';

const base = '/tardiness-settings';
const field = 'mt-1 block w-full rounded-md border bg-background p-2 text-sm';
const types = {
    duration: 'Durasi',
    frequency: 'Frekuensi',
    combined: 'Kombinasi',
};
type Category = {
    id: number;
    code: string;
    name: string;
    criteria_type: keyof typeof types;
    min_late_minutes: number | null;
    max_late_minutes: number | null;
    min_frequency_in_period: number | null;
    frequency_period_days: number | null;
    notify_parent: boolean;
    is_active: boolean;
    default_action: string | null;
    tardiness_records_exists: boolean;
};
type Props = {
    years: {
        id: number;
        name: string;
        semester: string;
        start_date: string;
        end_date: string;
    }[];
    schedules: {
        id: number;
        academic_year_id: number;
        effective_date: string;
        scheduled_time: string;
        tolerance: number;
    }[];
    categories: Category[];
};
function Feedback({
    errors,
    recentlySuccessful,
}: {
    errors: Record<string, string>;
    recentlySuccessful: boolean;
}) {
    return (
        <div role="status">
            {Object.values(errors).map((e) => (
                <p className="text-sm text-destructive" key={e}>
                    {e}
                </p>
            ))}
            {recentlySuccessful && 'Perubahan tersimpan.'}
        </div>
    );
}
function RuleEditor({ rule, reset }: { rule?: Category; reset: () => void }) {
    const form = useForm({
        code: rule?.code ?? '',
        name: rule?.name ?? '',
        criteria_type: rule?.criteria_type ?? 'duration',
        min_late_minutes: String(rule?.min_late_minutes ?? ''),
        max_late_minutes: String(rule?.max_late_minutes ?? ''),
        min_frequency_in_period: String(rule?.min_frequency_in_period ?? ''),
        frequency_period_days: String(rule?.frequency_period_days ?? ''),
        notify_parent: rule?.notify_parent ?? false,
        is_active: rule?.is_active ?? true,
        default_action: rule?.default_action ?? '',
    });
    const { data: d, setData } = form;
    const duration = d.criteria_type !== 'frequency',
        frequency = d.criteria_type !== 'duration';
    const [time, setTime] = useState('07:00'),
        [arrival, setArrival] = useState('07:10'),
        [count, setCount] = useState('1');
    const minutes = (v: string) =>
        Number(v.slice(0, 2)) * 60 + Number(v.slice(3));
    const delta = minutes(arrival) - minutes(time);
    const matches =
        time &&
        arrival &&
        delta > 0 &&
        (!duration ||
            (+d.min_late_minutes > 0 &&
                delta >= +d.min_late_minutes &&
                (!d.max_late_minutes || delta <= +d.max_late_minutes))) &&
        (!frequency ||
            (+d.min_frequency_in_period > 0 &&
                +count >= +d.min_frequency_in_period &&
                +count <= +d.frequency_period_days));
    return (
        <form
            className={panel}
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((values) => ({
                    ...values,
                    min_late_minutes: duration ? d.min_late_minutes : null,
                    max_late_minutes: duration ? d.max_late_minutes : null,
                    min_frequency_in_period: frequency
                        ? d.min_frequency_in_period
                        : null,
                    frequency_period_days: frequency
                        ? d.frequency_period_days
                        : null,
                }));
                if (rule)
                    form.put(base + '/categories/' + rule.id, {
                        preserveScroll: true,
                    });
                else
                    form.post(base + '/categories', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
            }}
        >
            <h2 className="text-lg font-semibold">
                {rule ? 'Ubah ' + rule.code : 'Kategori baru'}
            </h2>
            {rule?.tardiness_records_exists && (
                <p>
                    Kategori sudah digunakan. Untuk mengubah aturan, nonaktifkan
                    lalu buat versi baru dengan kode berbeda.
                </p>
            )}
            <fieldset
                disabled={rule?.tardiness_records_exists}
                className="grid gap-4 disabled:opacity-70 sm:grid-cols-2"
            >
                <label>
                    Kode
                    <input
                        className={field}
                        required
                        maxLength={30}
                        value={d.code}
                        onChange={(e) => setData('code', e.target.value)}
                    />
                </label>
                <label>
                    Nama
                    <input
                        className={field}
                        required
                        maxLength={80}
                        value={d.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </label>
                <label className="sm:col-span-2">
                    Kriteria
                    <select
                        className={field}
                        value={d.criteria_type}
                        onChange={(e) =>
                            setData(
                                'criteria_type',
                                e.target.value as keyof typeof types,
                            )
                        }
                    >
                        {Object.entries(types).map(([key, v]) => (
                            <option key={key} value={key}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                {duration && (
                    <>
                        <label>
                            Minimum menit
                            <input
                                type="number"
                                className={field}
                                required
                                min={1}
                                value={d.min_late_minutes}
                                onChange={(e) =>
                                    setData('min_late_minutes', e.target.value)
                                }
                            />
                        </label>
                        <label>
                            Maksimum menit
                            <input
                                type="number"
                                className={field}
                                placeholder="Tanpa batas"
                                min={1}
                                value={d.max_late_minutes}
                                onChange={(e) =>
                                    setData('max_late_minutes', e.target.value)
                                }
                            />
                        </label>
                    </>
                )}
                {frequency && (
                    <>
                        <label>
                            Minimum kejadian
                            <input
                                type="number"
                                className={field}
                                required
                                min={1}
                                value={d.min_frequency_in_period}
                                onChange={(e) =>
                                    setData(
                                        'min_frequency_in_period',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Jumlah hari kalender
                            <input
                                type="number"
                                className={field}
                                required
                                min={1}
                                value={d.frequency_period_days}
                                onChange={(e) =>
                                    setData(
                                        'frequency_period_days',
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                    </>
                )}
                <label className="sm:col-span-2">
                    Saran tindakan
                    <textarea
                        className={field}
                        maxLength={2000}
                        value={d.default_action}
                        onChange={(e) =>
                            setData('default_action', e.target.value)
                        }
                    />
                </label>
                <label>
                    <input
                        type="checkbox"
                        checked={d.notify_parent}
                        onChange={(e) =>
                            setData('notify_parent', e.target.checked)
                        }
                    />{' '}
                    Beri tahu wali
                </label>
            </fieldset>
            <label>
                <input
                    type="checkbox"
                    checked={d.is_active}
                    onChange={(e) => setData('is_active', e.target.checked)}
                />{' '}
                Kategori aktif
            </label>
            <div className="space-y-3 rounded-lg bg-muted p-4 text-sm">
                <h3 className="font-medium">
                    Uji kriteria ini tanpa toleransi
                </h3>
                <div className="grid gap-2 sm:grid-cols-3">
                    <label>
                        Jadwal
                        <input
                            className={field}
                            type="time"
                            value={time}
                            onChange={(e) => setTime(e.target.value)}
                        />
                    </label>
                    <label>
                        Datang
                        <input
                            className={field}
                            type="time"
                            value={arrival}
                            onChange={(e) => setArrival(e.target.value)}
                        />
                    </label>
                    {frequency && (
                        <label>
                            Kejadian
                            <input
                                className={field}
                                type="number"
                                value={count}
                                onChange={(e) => setCount(e.target.value)}
                            />
                        </label>
                    )}
                </div>
                <p>
                    {Math.max(delta, 0)} menit ·{' '}
                    {matches ? 'Memenuhi kriteria' : 'Tidak memenuhi kriteria'}
                </p>
            </div>
            <Feedback {...form} />
            <Button disabled={form.processing}>Simpan kategori</Button>{' '}
            {rule && (
                <Button variant="outline" type="button" onClick={reset}>
                    Kategori baru
                </Button>
            )}
        </form>
    );
}
export default function Settings({ years, schedules, categories }: Props) {
    const [id, select] = useState<number>();
    const form = useForm({
        academic_year_id: years[0]?.id,
        effective_date: years[0]?.start_date.slice(0, 10) ?? '',
        scheduled_time: '',
        tolerance: '0',
    });
    const year = years.find((y) => y.id === form.data.academic_year_id);
    const current = schedules.filter((s) => s.academic_year_id === year?.id);
    return (
        <main className={main}>
            <Head title="Aturan keterlambatan" />
            <h1 className="text-2xl font-semibold">Aturan keterlambatan</h1>
            <section className={panel}>
                <h2 className="text-lg font-semibold">
                    Jadwal masuk sekolah · WIB
                </h2>
                {year ? (
                    <>
                        <form
                            className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-5"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(base + '/schedule', {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <label>
                                Semester
                                <select
                                    className={field}
                                    value={year.id}
                                    onChange={(e) => {
                                        const next = years.find(
                                            (y) => y.id === +e.target.value,
                                        )!;
                                        form.setData({
                                            ...form.data,
                                            academic_year_id: next.id,
                                            effective_date:
                                                next.start_date.slice(0, 10),
                                            scheduled_time: '',
                                            tolerance: '0',
                                        });
                                    }}
                                >
                                    {years.map((y) => (
                                        <option key={y.id} value={y.id}>
                                            {y.name} ·{' '}
                                            {y.semester === 'odd'
                                                ? 'Ganjil'
                                                : 'Genap'}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label>
                                Berlaku mulai
                                <input
                                    type="date"
                                    className={field}
                                    min={year.start_date.slice(0, 10)}
                                    max={year.end_date.slice(0, 10)}
                                    required
                                    value={form.data.effective_date}
                                    onChange={(e) =>
                                        form.setData(
                                            'effective_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label>
                                Jam masuk
                                <input
                                    type="time"
                                    className={field}
                                    required
                                    value={form.data.scheduled_time}
                                    onChange={(e) =>
                                        form.setData(
                                            'scheduled_time',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label>
                                Toleransi (menit)
                                <input
                                    type="number"
                                    min={0}
                                    required
                                    className={field}
                                    value={form.data.tolerance}
                                    onChange={(e) =>
                                        form.setData(
                                            'tolerance',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <Button disabled={form.processing}>
                                {current.some(
                                    (s) =>
                                        s.effective_date ===
                                        form.data.effective_date,
                                )
                                    ? 'Perbarui jadwal'
                                    : 'Tambah jadwal'}
                            </Button>
                        </form>
                        <Feedback {...form} />
                        <p className="text-sm text-muted-foreground">
                            Jadwal berlaku hingga perubahan berikutnya. Presensi
                            terverifikasi mempertahankan jadwal saat verifikasi.
                        </p>
                        {current.length === 0 && (
                            <p>Belum ada jadwal untuk semester ini.</p>
                        )}
                        {current.map((s) => (
                            <button
                                className="block text-sm underline"
                                key={s.id}
                                onClick={() =>
                                    form.setData({
                                        ...form.data,
                                        effective_date: s.effective_date,
                                        scheduled_time: s.scheduled_time.slice(
                                            0,
                                            5,
                                        ),
                                        tolerance: String(s.tolerance),
                                    })
                                }
                            >
                                {s.effective_date} ·{' '}
                                {s.scheduled_time.slice(0, 5)} WIB +{' '}
                                {s.tolerance} menit
                            </button>
                        ))}
                    </>
                ) : (
                    <p>Tambahkan semester terlebih dahulu.</p>
                )}
            </section>
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <section className={panel}>
                    <h2 className="text-lg font-semibold">
                        Kategori semua semester
                    </h2>
                    <p className="text-sm">
                        Prioritas dari tertinggi adalah kombinasi, frekuensi,
                        lalu durasi. Pilih kode untuk mengubah aturan.
                    </p>
                    <div className="overflow-x-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Kriteria</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {categories.map((c) => (
                                    <tr key={c.id}>
                                        <td>
                                            <button
                                                className="underline"
                                                onClick={() => select(c.id)}
                                            >
                                                {c.code} · {c.name}
                                            </button>
                                        </td>
                                        <td>
                                            {types[c.criteria_type]}
                                            {c.min_late_minutes && (
                                                <div>
                                                    {c.min_late_minutes}–
                                                    {c.max_late_minutes ?? '∞'}{' '}
                                                    menit
                                                </div>
                                            )}
                                            {c.frequency_period_days && (
                                                <div>
                                                    ≥{c.min_frequency_in_period}{' '}
                                                    kali /{' '}
                                                    {c.frequency_period_days}{' '}
                                                    hari
                                                </div>
                                            )}
                                        </td>
                                        <td>
                                            {c.is_active ? 'Aktif' : 'Nonaktif'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {!categories.length && <p>Belum ada kategori.</p>}
                </section>
                <RuleEditor
                    key={id ?? 'new'}
                    rule={categories.find((c) => c.id === id)}
                    reset={() => select(undefined)}
                />
            </div>
        </main>
    );
}
