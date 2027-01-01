import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, Pencil, Trash2 } from 'lucide-react';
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

type Year = {
    id: number;
    name: string;
    semester: string;
    start_date: string;
    end_date: string;
    is_active: boolean;
};
type Room = {
    id: number;
    name: string;
    grade_level: number;
    homeroom_teacher_id: number | null;
    homeroom_teacher: { name: string } | null;
    students_count: number;
    has_history: boolean;
};
type Props = {
    years: Year[];
    selectedId: number | null;
    classes: Room[];
    teachers: { id: number; name: string; username: string | null }[];
    actions: string[];
    date: string;
    today: string;
    place: number;
};
type Edit =
    | { mode: 'create'; room?: undefined }
    | { mode: 'edit' | 'delete' | 'place'; room: Room };
const grades = [7, 8, 9];
const select = 'block h-9 rounded-md border bg-background px-3 text-sm';
const period = (year: Year) =>
    year.name + ' · ' + (year.semester === 'odd' ? 'Ganjil' : 'Genap');
const titles = {
    create: 'Tambah kelas',
    edit: 'Ubah kelas',
    delete: 'Hapus kelas',
    place: 'Tambah siswa ke kelas',
};

function Editor({
    year,
    teachers,
    actions,
    today,
    date,
    edit,
    grade,
    close,
}: Pick<Props, 'teachers' | 'actions' | 'today' | 'date'> & {
    year: Year;
    edit: Edit;
    grade: number;
    close: () => void;
}) {
    const { mode, room } = edit;
    const form = useForm({
        name: room?.name ?? '',
        grade_level: room?.grade_level ?? (grade || 7),
        homeroom_teacher_id: room?.homeroom_teacher_id ?? null,
        student_number: '',
        date,
    });
    const { data, setData } = form;
    const url = '/academic-years/' + year.id + '/classes';
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            close();
            toast.success('Perubahan tersimpan.');
        },
    };
    const future = year.start_date > today;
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
                        {period(year)}
                        {room && ' · ' + room.name}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (mode === 'delete')
                            return form.delete(url + '/' + room.id, options);
                        if (mode === 'place') {
                            form.transform(({ student_number, date }) => ({
                                student_number,
                                date,
                            }));
                            return form.post(
                                url + '/' + room.id + '/placements',
                                options,
                            );
                        }
                        form.transform(
                            ({ name, grade_level, homeroom_teacher_id }) => ({
                                name,
                                grade_level,
                                homeroom_teacher_id,
                            }),
                        );
                        if (mode === 'edit')
                            form.put(url + '/' + room.id, options);
                        else form.post(url, options);
                    }}
                >
                    {mode === 'delete' ? (
                        <p>
                            Hapus kelas {room.name} beserta semua izin aksesnya?
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    ) : mode === 'place' ? (
                        <>
                            <p>
                                Masukkan NIS siswa aktif yang sudah terdaftar.
                                Penempatan sebelumnya akan berakhir sehari
                                sebelum tanggal yang dipilih.
                            </p>
                            {future ? (
                                <p>
                                    Penempatan tersedia mulai {year.start_date}.
                                </p>
                            ) : (
                                <>
                                    <label className="block">
                                        NIS siswa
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
                                        Mulai ditempatkan
                                        <Input
                                            type="date"
                                            required
                                            min={year.start_date}
                                            max={
                                                year.end_date < today
                                                    ? year.end_date
                                                    : today
                                            }
                                            value={
                                                data.date > today
                                                    ? ''
                                                    : data.date
                                            }
                                            onChange={(e) =>
                                                setData('date', e.target.value)
                                            }
                                        />
                                    </label>
                                </>
                            )}
                        </>
                    ) : (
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
                                    className={select + ' w-full'}
                                    value={data.grade_level}
                                    onChange={(e) =>
                                        setData(
                                            'grade_level',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {grades.map((g) => (
                                        <option key={g}>{g}</option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                Wali kelas
                                <select
                                    className={select + ' w-full'}
                                    value={data.homeroom_teacher_id ?? ''}
                                    onChange={(e) =>
                                        setData(
                                            'homeroom_teacher_id',
                                            Number(e.target.value) || null,
                                        )
                                    }
                                >
                                    <option value="">Belum ditugaskan</option>
                                    {room?.homeroom_teacher_id &&
                                        !teachers.some(
                                            (t) =>
                                                t.id ===
                                                room.homeroom_teacher_id,
                                        ) && (
                                            <option
                                                disabled
                                                value={room.homeroom_teacher_id}
                                            >
                                                {room.homeroom_teacher?.name}{' '}
                                                (tidak tersedia)
                                            </option>
                                        )}
                                    {teachers.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name} ·{' '}
                                            {t.username ?? '#' + t.id}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {!teachers.length && (
                                <Link
                                    className="block underline"
                                    href="/accounts"
                                >
                                    Siapkan akun petugas dengan tugas wali kelas
                                </Link>
                            )}
                            {data.homeroom_teacher_id !==
                                (room?.homeroom_teacher_id ?? null) && (
                                <div className="space-y-2 rounded-md bg-muted p-3">
                                    {room?.homeroom_teacher && (
                                        <p>
                                            Izin dari tugas wali{' '}
                                            {room.homeroom_teacher.name} akan
                                            dicabut. Izin manual tetap berlaku.
                                        </p>
                                    )}
                                    {data.homeroom_teacher_id && (
                                        <p>
                                            Izin wali baru mengikuti templat
                                            sekolah.{' '}
                                            {actions.join(', ') ||
                                                'Templat belum memiliki izin.'}
                                        </p>
                                    )}
                                </div>
                            )}
                        </>
                    )}
                    {Object.values(form.errors).map((error, i) => (
                        <p role="alert" className="text-destructive" key={i}>
                            {error}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Batal
                        </Button>
                        <Button
                            disabled={
                                form.processing || (mode === 'place' && future)
                            }
                            variant={
                                mode === 'delete' ? 'destructive' : 'default'
                            }
                        >
                            {mode === 'delete'
                                ? 'Hapus'
                                : mode === 'place'
                                  ? 'Tempatkan siswa'
                                  : 'Simpan'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Classes(props: Props) {
    const { years, selectedId, classes, place, date } = props;
    const year = years.find((y) => y.id === selectedId);
    const destination = classes.find((c) => c.id === place);
    const [edit, setEdit] = useState<Edit | undefined>(
        destination ? { mode: 'place', room: destination } : undefined,
    );
    const [grade, setGrade] = useState(0);
    const close = () => {
        setEdit(undefined);
        if (place)
            router.get(
                '/classes',
                { year: selectedId, date },
                { replace: true, preserveScroll: true },
            );
    };
    return (
        <main className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
            <Head title="Kelas dan wali kelas" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">Kelas dan wali kelas</h1>
                {year && (
                    <Button onClick={() => setEdit({ mode: 'create' })}>
                        <Plus />
                        Tambah kelas
                    </Button>
                )}
            </header>
            {!year ? (
                <Link className="underline" href="/academic-years">
                    Buat semester terlebih dahulu
                </Link>
            ) : (
                <>
                    <div className="flex flex-wrap gap-4 text-sm">
                        <label>
                            Semester
                            <select
                                className={select}
                                value={year.id}
                                onChange={(e) =>
                                    router.get('/classes', {
                                        year: e.target.value,
                                    })
                                }
                            >
                                {years.map((y) => (
                                    <option value={y.id} key={y.id}>
                                        {period(y)}
                                        {y.is_active ? ' · Aktif' : ''}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Tingkat
                            <select
                                className={select}
                                value={grade}
                                onChange={(e) =>
                                    setGrade(Number(e.target.value))
                                }
                            >
                                <option value={0}>Semua tingkat</option>
                                {grades.map((g) => (
                                    <option key={g}>{g}</option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Tanggal acuan
                            <Input
                                type="date"
                                min={year.start_date}
                                max={year.end_date}
                                value={date}
                                onChange={(e) => {
                                    if (
                                        e.target.value &&
                                        e.target.validity.valid
                                    )
                                        router.get(
                                            '/classes',
                                            {
                                                year: year.id,
                                                date: e.target.value,
                                            },
                                            { preserveState: true },
                                        );
                                }}
                            />
                        </label>
                    </div>
                    {grades
                        .filter((g) => !grade || grade === g)
                        .map((g) => {
                            const rows = classes.filter(
                                (c) => c.grade_level === g,
                            );
                            return (
                                <section
                                    key={g}
                                    className="overflow-hidden rounded-xl border"
                                >
                                    <h2 className="flex justify-between bg-muted/60 px-4 py-3 font-semibold">
                                        Tingkat {g}
                                        <span className="text-sm font-normal text-muted-foreground">
                                            {rows.length} kelas ·{' '}
                                            {rows.reduce(
                                                (n, c) => n + c.students_count,
                                                0,
                                            )}{' '}
                                            siswa
                                        </span>
                                    </h2>
                                    {!rows.length && (
                                        <p className="p-4 text-sm text-muted-foreground">
                                            Belum ada kelas tingkat {g} pada
                                            semester ini.
                                        </p>
                                    )}
                                    <ul className="divide-y">
                                        {rows.map((c) => (
                                            <li
                                                key={c.id}
                                                className="grid items-center gap-3 p-4 text-sm md:grid-cols-[1fr_2fr_1fr_auto]"
                                            >
                                                <Link
                                                    className="font-semibold underline underline-offset-4"
                                                    href={
                                                        '/classes/' +
                                                        c.id +
                                                        '/students?date=' +
                                                        date
                                                    }
                                                >
                                                    {c.name}
                                                </Link>
                                                <div>
                                                    <span className="block text-xs text-muted-foreground">
                                                        Wali kelas
                                                    </span>
                                                    {c.homeroom_teacher?.name ??
                                                        'Belum ditugaskan'}
                                                </div>
                                                <Link
                                                    className="hover:underline"
                                                    href={
                                                        '/classes/' +
                                                        c.id +
                                                        '/students?date=' +
                                                        date
                                                    }
                                                >
                                                    {c.students_count} siswa
                                                </Link>
                                                <div className="flex flex-wrap items-center gap-1">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEdit({
                                                                mode: 'place',
                                                                room: c,
                                                            })
                                                        }
                                                    >
                                                        {c.students_count
                                                            ? 'Tempatkan siswa'
                                                            : 'Tambah siswa'}
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={
                                                            'Ubah ' + c.name
                                                        }
                                                        onClick={() =>
                                                            setEdit({
                                                                mode: 'edit',
                                                                room: c,
                                                            })
                                                        }
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <span
                                                        title={
                                                            c.has_history
                                                                ? 'Kelas dengan riwayat siswa tidak dapat dihapus.'
                                                                : 'Hapus kelas'
                                                        }
                                                    >
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            disabled={
                                                                c.has_history
                                                            }
                                                            aria-label={
                                                                'Hapus ' +
                                                                c.name
                                                            }
                                                            onClick={() =>
                                                                setEdit({
                                                                    mode: 'delete',
                                                                    room: c,
                                                                })
                                                            }
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    </span>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}
                    {edit && (
                        <Editor
                            {...props}
                            year={year}
                            edit={edit}
                            grade={grade}
                            close={close}
                        />
                    )}
                </>
            )}
        </main>
    );
}
