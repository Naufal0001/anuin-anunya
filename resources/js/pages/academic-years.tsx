import { Head, Link, useForm, router } from '@inertiajs/react';
import { Plus, CheckCircle2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

type Summary = {
    id: number;
    name: string;
    semester: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
};
type Year = Summary & {
    classes: { id: number; name: string; students_count: number }[];
    attendances_count: number;
    tardiness_records_count: number;
    violation_records_count: number;
};
const base = '/academic-years';
const label = (y: Summary) =>
    y.name + ' · ' + (y.semester === 'odd' ? 'Ganjil' : 'Genap');
const date = (d: string) =>
    new Date(d + 'T00:00:00').toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
const range = (y: Summary) => date(y.start_date) + ' – ' + date(y.end_date);
const selectStyle = 'block h-9 rounded-md border bg-background px-3 text-sm';
type Mode = 'add' | 'edit' | 'activate' | 'delete' | 'class' | 'place';
const titles = {
    add: 'Tambah semester',
    edit: 'Ubah semester',
    activate: 'Aktifkan semester',
    delete: 'Hapus semester',
    class: 'Tambah kelas',
    place: 'Tempatkan siswa',
};

function Editor({
    mode,
    year,
    active,
    destination,
    today,
    close,
}: {
    mode: Mode;
    year?: Year;
    active?: Summary;
    destination?: Year['classes'][number];
    today: string;
    close: () => void;
}) {
    const edit = mode === 'edit' ? year : undefined;
    const form = useForm({
        name: edit?.name ?? '',
        semester: edit?.semester ?? 'odd',
        start_date: edit?.start_date ?? '',
        end_date: edit?.end_date ?? '',
        grade_level: '7',
        current_id: active?.id ?? null,
        confirm_empty: false,
        student_number: '',
        date: today,
    });
    const path = base + '/' + year?.id;
    const { data, setData } = form;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{titles[mode]}</DialogTitle>
                    <DialogDescription>
                        {mode === 'add'
                            ? 'Semester baru disimpan dalam keadaan nonaktif.'
                            : year && label(year) + ' · ' + range(year)}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const options = {
                            preserveScroll: true,
                            onSuccess: () => {
                                close();
                                toast.success('Perubahan tersimpan.');
                            },
                        };
                        form.transform(
                            ({
                                name,
                                semester,
                                start_date,
                                end_date,
                                grade_level,
                                current_id,
                                confirm_empty,
                                student_number,
                                date,
                            }) => {
                                switch (mode) {
                                    case 'activate':
                                        return { current_id, confirm_empty };
                                    case 'class':
                                        return { name, grade_level };
                                    case 'place':
                                        return { student_number, date };
                                    case 'delete':
                                        return {};
                                    default:
                                        return {
                                            name,
                                            semester,
                                            start_date,
                                            end_date,
                                        };
                                }
                            },
                        );
                        switch (mode) {
                            case 'place':
                                form.post(
                                    path +
                                        '/classes/' +
                                        destination?.id +
                                        '/placements',
                                    options,
                                );
                                break;
                            case 'add':
                                form.post(base, options);
                                break;
                            case 'edit':
                                form.put(path, options);
                                break;
                            case 'class':
                                form.post(path + '/classes', options);
                                break;
                            case 'delete':
                                form.delete(path, options);
                                break;
                            case 'activate':
                                form.put(path + '/activate', options);
                                break;
                        }
                    }}
                >
                    {(mode === 'add' || mode === 'edit') && (
                        <>
                            <label className="block">
                                Tahun ajaran
                                <Input
                                    required
                                    maxLength={20}
                                    placeholder="2026/2027"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                Semester
                                <select
                                    className={selectStyle + ' w-full'}
                                    value={data.semester}
                                    onChange={(e) =>
                                        setData('semester', e.target.value)
                                    }
                                >
                                    <option value="odd">Ganjil</option>
                                    <option value="even">Genap</option>
                                </select>
                            </label>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <label>
                                    Tanggal awal
                                    <Input
                                        required
                                        type="date"
                                        value={data.start_date}
                                        onChange={(e) =>
                                            setData(
                                                'start_date',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label>
                                    Tanggal akhir
                                    <Input
                                        required
                                        type="date"
                                        min={data.start_date}
                                        value={data.end_date}
                                        onChange={(e) =>
                                            setData('end_date', e.target.value)
                                        }
                                    />
                                </label>
                            </div>
                        </>
                    )}
                    {mode === 'place' && year && (
                        <>
                            <p>Kelas tujuan · {destination?.name}</p>
                            <label className="block">
                                NIS siswa aktif
                                <Input
                                    required
                                    maxLength={30}
                                    value={data.student_number}
                                    onChange={(e) =>
                                        setData(
                                            'student_number',
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="block">
                                Berlaku mulai
                                <Input
                                    type="date"
                                    required
                                    min={year.start_date}
                                    max={
                                        today < year.end_date
                                            ? today
                                            : year.end_date
                                    }
                                    value={data.date}
                                    onChange={(e) =>
                                        setData('date', e.target.value)
                                    }
                                />
                            </label>
                            <p className="text-sm text-muted-foreground">
                                Penempatan sebelumnya berakhir paling lambat
                                sehari sebelum tanggal ini. Perpindahan tidak
                                mengubah transaksi yang sudah dicatat.
                            </p>
                        </>
                    )}
                    {mode === 'class' && (
                        <>
                            <label className="block">
                                Nama kelas
                                <Input
                                    required
                                    maxLength={30}
                                    placeholder="VII A"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                Tingkat
                                <select
                                    className={selectStyle + ' w-full'}
                                    value={data.grade_level}
                                    onChange={(e) =>
                                        setData('grade_level', e.target.value)
                                    }
                                >
                                    {[7, 8, 9].map((n) => (
                                        <option key={n}>{n}</option>
                                    ))}
                                </select>
                            </label>
                        </>
                    )}
                    {mode === 'activate' && year && (
                        <>
                            <p>
                                {active
                                    ? 'Semester yang akan dinonaktifkan adalah ' +
                                      label(active) +
                                      '.'
                                    : 'Belum ada semester aktif.'}
                            </p>
                            <p>
                                {year.classes.length} kelas ·{' '}
                                {year.classes.reduce(
                                    (sum, c) => sum + c.students_count,
                                    0,
                                )}{' '}
                                siswa aktif
                            </p>
                            {(!year.classes.length ||
                                year.classes.some(
                                    (c) => !c.students_count,
                                )) && (
                                <label className="flex items-start gap-2 rounded-lg border p-3">
                                    <input
                                        type="checkbox"
                                        required
                                        className="mt-1"
                                        checked={data.confirm_empty}
                                        onChange={(e) =>
                                            setData(
                                                'confirm_empty',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    <span>
                                        {year.classes.length
                                            ? 'Ada kelas tanpa siswa aktif.'
                                            : 'Belum ada kelas.'}{' '}
                                        Saya tetap ingin mengaktifkan semester
                                        ini.
                                    </span>
                                </label>
                            )}
                            <p>
                                Siswa tidak dipindahkan otomatis. Pastikan
                                penempatan siswa dan izin kelas sudah sesuai
                                sebelum membuka pencatatan.
                            </p>
                        </>
                    )}
                    {mode === 'delete' && (
                        <p>Hapus semester ini secara permanen?</p>
                    )}
                    {Object.values(form.errors).map((message, i) => (
                        <p
                            role="alert"
                            key={i}
                            className="text-sm text-destructive"
                        >
                            {message}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Batal
                        </Button>
                        <Button
                            disabled={form.processing}
                            variant={
                                mode === 'delete' ? 'destructive' : 'default'
                            }
                        >
                            {mode === 'delete' || mode === 'activate'
                                ? titles[mode]
                                : 'Simpan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AcademicYears({
    years,
    selectedId,
    today,
}: {
    years: Summary[];
    selectedId: number | null;
    today: string;
}) {
    const active = years.find((y) => y.is_active);
    const [destination, setDestination] = useState<Year['classes'][number]>();
    const year = years.find((y) => y.id === selectedId) as Year | undefined;
    const [mode, setMode] = useState<Mode>();
    return (
        <main className="mx-auto w-full max-w-6xl space-y-6 p-5 md:p-10">
            <Head title="Tahun ajaran dan semester" />
            <header className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-2xl font-semibold">
                    Tahun ajaran dan semester
                </h1>
                <Button onClick={() => setMode('add')}>
                    <Plus />
                    Tambah semester
                </Button>
            </header>
            <section className="rounded-xl border bg-muted/40 p-5">
                {active ? (
                    <>
                        <h2 className="flex items-center gap-2 font-medium">
                            <CheckCircle2 className="size-5 text-emerald-600" />
                            Aktif · {label(active)}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {range(active)}
                        </p>
                        {(today < active.start_date ||
                            today > active.end_date) && (
                            <p className="mt-2 text-sm">
                                Hari ini di luar rentang semester aktif.
                                Penugasan petugas belum tersedia.
                            </p>
                        )}
                    </>
                ) : (
                    <>
                        <h2 className="font-medium">
                            Belum ada semester aktif
                        </h2>
                        <p className="text-sm">
                            Tambahkan atau pilih semester, periksa kelas, lalu
                            klik Aktifkan. Presensi dan insiden belum dapat
                            dicatat.
                        </p>
                    </>
                )}
            </section>
            {year && (
                <div className="grid items-start gap-5 lg:grid-cols-[2fr_3fr]">
                    <section className="space-y-2">
                        <h2 className="font-medium">Daftar semester</h2>
                        {years.map((y) => (
                            <button
                                key={y.id}
                                type="button"
                                aria-pressed={year.id === y.id}
                                onClick={() =>
                                    router.get(
                                        base,
                                        { year: y.id },
                                        { preserveScroll: true },
                                    )
                                }
                                className="block w-full cursor-pointer rounded-xl border p-4 text-left hover:bg-muted aria-pressed:border-primary aria-pressed:bg-muted"
                            >
                                <span className="flex flex-wrap justify-between gap-2 font-medium">
                                    {label(y)}
                                    {y.is_active && (
                                        <span className="text-sm text-emerald-700 dark:text-emerald-400">
                                            Aktif
                                        </span>
                                    )}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {range(y)}
                                </span>
                            </button>
                        ))}
                    </section>
                    <section className="space-y-5 rounded-xl border p-5">
                        <div>
                            <h2 className="text-lg font-semibold">
                                {label(year)}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {range(year)}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {!year.is_active && (
                                <Button
                                    size="sm"
                                    onClick={() => setMode('activate')}
                                >
                                    Aktifkan
                                </Button>
                            )}
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setMode('edit')}
                            >
                                Ubah
                            </Button>
                            {!year.is_active &&
                                !year.classes.length &&
                                !year.attendances_count &&
                                !year.tardiness_records_count &&
                                !year.violation_records_count && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="text-destructive"
                                        onClick={() => setMode('delete')}
                                    >
                                        Hapus
                                    </Button>
                                )}
                        </div>
                        <div>
                            <h3 className="mb-2 font-medium">
                                Rekap semester terpilih
                            </h3>
                            <dl className="divide-y rounded-lg bg-muted/50 px-4">
                                {[
                                    ['Presensi', year.attendances_count],
                                    [
                                        'Keterlambatan',
                                        year.tardiness_records_count,
                                    ],
                                    [
                                        'Pelanggaran',
                                        year.violation_records_count,
                                    ],
                                ].map(([title, n]) => (
                                    <div
                                        className="flex justify-between py-2 text-sm"
                                        key={title}
                                    >
                                        <dt>{title}</dt>
                                        <dd className="font-semibold">{n}</dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="font-medium">
                                Kelas dan siswa aktif
                            </h3>
                            <Link
                                className="text-sm underline"
                                href={'/classes?year=' + year.id}
                            >
                                Kelola kelas dan wali
                            </Link>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setMode('class')}
                            >
                                <Plus />
                                Tambah kelas
                            </Button>
                        </div>
                        {!year.classes.length ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada kelas pada semester ini.
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {year.classes.map((c) => (
                                    <li
                                        key={c.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                                    >
                                        <Link
                                            className="underline"
                                            href={
                                                '/classes/' + c.id + '/students'
                                            }
                                        >
                                            {c.name}
                                        </Link>
                                        <span>
                                            {c.students_count} siswa aktif
                                        </span>
                                        {today >= year.start_date &&
                                            today <= year.end_date && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => {
                                                        setDestination(c);
                                                        setMode('place');
                                                    }}
                                                >
                                                    Tempatkan siswa
                                                </Button>
                                            )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            )}
            {mode && (
                <Editor
                    mode={mode}
                    year={year}
                    active={active}
                    today={today}
                    destination={destination}
                    close={() => setMode(undefined)}
                />
            )}
        </main>
    );
}
