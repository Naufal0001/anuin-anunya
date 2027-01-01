import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Search } from 'lucide-react';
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

const statuses = {
    active: 'Aktif',
    graduated: 'Lulus',
    transferred: 'Pindah sekolah',
    inactive: 'Nonaktif',
};
const genders = { male: 'Laki-laki', female: 'Perempuan' };
type Room = { id: number; name: string; year: string; semester: string };
type Student = {
    id: number;
    full_name: string;
    student_number: string;
    national_student_number: string | null;
    biometric_user_id: string | null;
    gender: keyof typeof genders;
    status: keyof typeof statuses;
    class_id: number;
    displayed_class_id: number;
};
type Props = {
    classes: Room[];
    filters: { q?: string; status?: string; class_id?: string; date?: string };
    students: {
        data: Student[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
};
const selectStyle =
    'block h-9 w-full rounded-md border bg-background px-3 text-sm';
const roomLabel = (room: Room) =>
    room.name +
    ' · ' +
    room.year +
    ' ' +
    (room.semester === 'odd' ? 'Ganjil' : 'Genap');
const options = (items: Record<string, string>) =>
    Object.entries(items).map(([key, label]) => (
        <option key={key} value={key}>
            {label}
        </option>
    ));
const fields = [
    ['full_name', 'Nama lengkap', 120],
    ['student_number', 'NIS', 30],
    ['national_student_number', 'NISN (opsional)', 20],
    ['biometric_user_id', 'ID mesin (opsional)', 50],
] as const;

function Editor({
    student,
    classes,
    close,
}: {
    student: Student | null;
    classes: Room[];
    close: () => void;
}) {
    const form = useForm({
        full_name: student?.full_name ?? '',
        student_number: student?.student_number ?? '',
        national_student_number: student?.national_student_number ?? '',
        biometric_user_id: student?.biometric_user_id ?? '',
        gender: student?.gender ?? '',
        status: String(student?.status ?? 'active'),
        class_id: String(student?.class_id ?? ''),
    });
    const { data, setData, errors } = form;
    const error = (key: keyof typeof data) =>
        errors[key] && (
            <span className="block text-destructive" role="alert">
                {errors[key]}
            </span>
        );
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {student ? 'Ubah profil siswa' : 'Tambah siswa'}
                    </DialogTitle>
                    <DialogDescription>
                        {student
                            ? 'Ubah status untuk mempertahankan riwayat siswa.'
                            : 'Penempatan awal berlaku sepanjang semester kelas yang dipilih.'}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4 text-sm"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const config = {
                            preserveScroll: true,
                            onSuccess: () => {
                                close();
                                toast.success('Profil siswa tersimpan.');
                            },
                        };
                        if (student) {
                            form.transform((values) => ({
                                ...values,
                                class_id: undefined,
                            }));
                            form.put('/students/' + student.id, config);
                        } else form.post('/students', config);
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {fields.map(([key, label, max]) => (
                            <label key={key} className="space-y-1">
                                {label}
                                <Input
                                    value={data[key]}
                                    maxLength={max}
                                    required={
                                        key === 'full_name' ||
                                        key === 'student_number'
                                    }
                                    onChange={(e) =>
                                        setData(key, e.target.value)
                                    }
                                />
                                {error(key)}
                            </label>
                        ))}
                        <label className="space-y-1">
                            Jenis kelamin
                            <select
                                required
                                className={selectStyle}
                                value={data.gender}
                                onChange={(e) =>
                                    setData(
                                        'gender',
                                        e.target.value as typeof data.gender,
                                    )
                                }
                            >
                                <option value="">Pilih jenis kelamin</option>
                                {options(genders)}
                            </select>
                            {error('gender')}
                        </label>
                        <label className="space-y-1">
                            Status
                            <select
                                className={selectStyle}
                                value={data.status}
                                onChange={(e) =>
                                    setData('status', e.target.value)
                                }
                            >
                                {options(statuses)}
                            </select>
                            {error('status')}
                        </label>
                    </div>
                    <label className="block space-y-1">
                        {student ? 'Kelas terakhir' : 'Kelas awal'}
                        <select
                            className={selectStyle}
                            required
                            disabled={!!student}
                            value={data.class_id}
                            onChange={(e) =>
                                setData('class_id', e.target.value)
                            }
                        >
                            <option value="">Pilih kelas dan semester</option>
                            {classes.map((room) => (
                                <option key={room.id} value={room.id}>
                                    {roomLabel(room)}
                                </option>
                            ))}
                        </select>
                        {error('class_id')}
                    </label>
                    {student && (
                        <p className="text-muted-foreground">
                            Untuk pindah kelas, pilih kelas tujuan di menu{' '}
                            <Link className="underline" href="/classes">
                                Kelas dan wali kelas
                            </Link>
                            .
                        </p>
                    )}
                    {data.status !== 'active' && (
                        <p>
                            Siswa dengan status ini tidak dapat menerima catatan
                            baru.
                        </p>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Batal
                        </Button>
                        <Button disabled={form.processing}>Simpan</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Students({ classes, filters, students }: Props) {
    const [edit, setEdit] = useState<Student | null | undefined>();
    const rooms = new Map(classes.map((room) => [room.id, roomLabel(room)]));
    const close = () => setEdit(undefined);
    return (
        <main className="mx-auto w-full max-w-6xl min-w-0 space-y-6 p-4 md:p-8">
            <Head title="Data siswa" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">Data siswa</h1>
                {classes.length ? (
                    <Button onClick={() => setEdit(null)}>
                        <Plus />
                        Tambah siswa
                    </Button>
                ) : (
                    <Link href="/classes" className="underline">
                        Buat kelas terlebih dahulu
                    </Link>
                )}
            </header>
            <form
                className="grid items-end gap-3 text-sm sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto_auto_auto]"
                onSubmit={(event) => {
                    event.preventDefault();
                    const params = new URLSearchParams();
                    new FormData(event.currentTarget).forEach((v, k) => {
                        if (typeof v === 'string' && v) params.set(k, v);
                    });
                    router.get('/students?' + params.toString());
                }}
            >
                <label className="min-w-0 space-y-1">
                    Cari siswa
                    <Input
                        name="q"
                        placeholder="NIS atau nama"
                        maxLength={120}
                        defaultValue={filters.q ?? ''}
                    />
                </label>
                <label className="min-w-0 space-y-1">
                    Kelas
                    <select
                        className={selectStyle}
                        name="class_id"
                        defaultValue={filters.class_id ?? ''}
                    >
                        <option value="">Semua kelas</option>
                        {classes.map((room) => (
                            <option key={room.id} value={room.id}>
                                {roomLabel(room)}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    Status saat ini
                    <select
                        className={selectStyle}
                        name="status"
                        defaultValue={filters.status ?? ''}
                    >
                        <option value="">Semua status</option>
                        {options(statuses)}
                    </select>
                </label>
                <label className="space-y-1">
                    Tanggal penempatan
                    <Input
                        type="date"
                        name="date"
                        defaultValue={filters.date ?? ''}
                    />
                </label>
                <div className="flex items-center gap-3">
                    <Button variant="outline">
                        <Search />
                        Cari
                    </Button>
                    <Link className="underline" href="/students">
                        Reset
                    </Link>
                </div>
            </form>
            <p className="text-sm text-muted-foreground">
                {students.total} siswa ·{' '}
                {filters.date
                    ? 'Kelas pada ' +
                      new Date(filters.date + 'T00:00:00').toLocaleDateString(
                          'id-ID',
                          { dateStyle: 'long' },
                      )
                    : 'Kelas terakhir masing-masing siswa'}
            </p>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-left text-sm">
                    <thead className="bg-muted/50">
                        <tr>
                            {[
                                'Nama siswa',
                                'NIS',
                                'Kelas',
                                'NISN',
                                'ID mesin',
                                'Status saat ini',
                                'Aksi',
                            ].map((title) => (
                                <th
                                    className="p-3 font-medium whitespace-nowrap"
                                    key={title}
                                >
                                    {title}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {students.data.map((s) => (
                            <tr key={s.id} className="border-t [&>td]:p-3">
                                <td className="min-w-40 break-words">
                                    <strong>{s.full_name}</strong>
                                    <div className="text-muted-foreground">
                                        {genders[s.gender]}
                                    </div>
                                </td>
                                <td>{s.student_number}</td>
                                <td>{rooms.get(s.displayed_class_id)}</td>
                                <td>{s.national_student_number ?? '—'}</td>
                                <td>{s.biometric_user_id ?? '—'}</td>
                                <td>
                                    <span
                                        className={
                                            s.status === 'active'
                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        {statuses[s.status]}
                                    </span>
                                </td>
                                <td>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        aria-label={'Ubah ' + s.full_name}
                                        onClick={() => setEdit(s)}
                                    >
                                        <Pencil />
                                        Ubah
                                    </Button>
                                    <Link
                                        className="ml-3 underline"
                                        href={`/students/${s.id}/parents`}
                                        aria-label={
                                            'Kelola wali ' + s.full_name
                                        }
                                    >
                                        Wali
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {!students.data.length && (
                    <p className="p-8 text-center text-sm text-muted-foreground">
                        Tidak ada siswa yang sesuai.
                    </p>
                )}
            </div>
            {students.last_page > 1 && (
                <nav className="flex flex-wrap items-center justify-end gap-3 text-sm">
                    {students.prev_page_url && (
                        <Link href={students.prev_page_url}>Sebelumnya</Link>
                    )}
                    Halaman {students.current_page} dari {students.last_page}
                    {students.next_page_url && (
                        <Link href={students.next_page_url}>Berikutnya</Link>
                    )}
                </nav>
            )}
            {edit !== undefined && (
                <Editor student={edit} classes={classes} close={close} />
            )}
        </main>
    );
}
