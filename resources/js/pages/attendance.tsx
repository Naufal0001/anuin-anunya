import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { labels } from '@/lib/attendance';

type Row = {
    student: number;
    name: string;
    nis: string;
    active: boolean;
    id: number | null;
    version: string | null;
    verified: boolean;
    pending: boolean;
    arrival: string | null;
    departure: string | null;
    source: string | null;
    status: string | null;
    notes: string | null;
};
type Props = {
    room: number;
    rooms: { id: number; name: string }[];
    period: string;
    date: string;
    start: string;
    end: string;
    cutoff: string | null;
    rows: Row[];
    actions: string[];
    recap: boolean;
};
const sources: Record<string, string> = {
    manual_input: 'Manual',
    file_import: 'Impor CSV',
    biometric_sync: 'Biometrik',
};
const url = (room: number) => '/classes/' + room + '/attendance';
const selectStyle = 'block w-full rounded-md border bg-background p-2 text-sm';

function Errors({ errors }: { errors: Record<string, string> }) {
    return (
        <div role="alert" className="text-sm text-destructive">
            {Object.entries(errors).map(([key, msg]) => (
                <p key={key}>{msg}</p>
            ))}
            {errors.conflict && (
                <Button
                    variant="outline"
                    type="button"
                    onClick={() => router.get(window.location.href)}
                >
                    Muat ulang daftar
                </Button>
            )}
        </div>
    );
}

function Editor({
    row,
    date,
    room,
    cutoff,
    close,
}: { row: Row; close: () => void } & Pick<Props, 'date' | 'room' | 'cutoff'>) {
    const form = useForm({
        student: row.student,
        date,
        version: row.version,
        arrival: row.arrival ?? '',
        departure: row.departure ?? '',
        status: row.status ?? 'present',
        notes: row.notes ?? '',
        reason: '',
        clear_times: false,
    });
    const { data, setData } = form;
    const attending = ['present', 'late'].includes(data.status);
    const status = cutoff && data.arrival > cutoff ? 'late' : 'present';
    const { arrival, departure, notes, reason, ...generalErrors } = form.errors;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
        >
            <DialogContent className="max-h-[90dvh] overflow-auto">
                <DialogHeader>
                    <DialogTitle>
                        {row.id ? 'Koreksi draf' : 'Catat presensi'} ·{' '}
                        {row.name}
                    </DialogTitle>
                    <DialogDescription>
                        NIS {row.nis} · {date} · WIB
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4 text-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({
                            ...d,
                            status: attending ? status : d.status,
                            arrival: attending ? d.arrival : null,
                            departure: attending ? d.departure : null,
                        }));
                        form.submit(
                            row.id ? 'put' : 'post',
                            url(room) + (row.id ? '/' + row.id : ''),
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    toast.success('Draf tersimpan');
                                    close();
                                },
                            },
                        );
                    }}
                >
                    <label className="block">
                        Kehadiran
                        <select
                            className={selectStyle}
                            value={attending ? 'present' : data.status}
                            onChange={(e) =>
                                setData({
                                    ...data,
                                    status: e.target.value,
                                    clear_times: false,
                                })
                            }
                        >
                            <option value="present">
                                Hadir sesuai jam masuk
                            </option>
                            {['excused', 'sick', 'absent'].map((v) => (
                                <option key={v} value={v}>
                                    {labels[v]}
                                </option>
                            ))}
                        </select>
                    </label>
                    {attending ? (
                        <>
                            <div className="grid grid-cols-2 gap-3">
                                <label>
                                    Jam masuk
                                    <Input
                                        type="time"
                                        required
                                        aria-invalid={!!arrival}
                                        value={data.arrival}
                                        onChange={(e) =>
                                            setData('arrival', e.target.value)
                                        }
                                    />
                                    <span className="text-destructive">
                                        {arrival}
                                    </span>
                                </label>
                                <label>
                                    Jam pulang (opsional)
                                    <Input
                                        type="time"
                                        aria-invalid={!!departure}
                                        min={data.arrival || undefined}
                                        value={data.departure}
                                        onChange={(e) =>
                                            setData('departure', e.target.value)
                                        }
                                    />
                                    <span className="text-destructive">
                                        {departure}
                                    </span>
                                </label>
                            </div>
                            <p aria-live="polite">
                                {cutoff
                                    ? 'Batas ' +
                                      cutoff +
                                      ' WIB' +
                                      (data.arrival
                                          ? ' · ' + labels[status]
                                          : '')
                                    : 'Hubungi admin untuk mengatur batas masuk.'}
                            </p>
                        </>
                    ) : (
                        (row.arrival || row.departure) && (
                            <label className="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    required
                                    checked={data.clear_times}
                                    onChange={(e) =>
                                        setData('clear_times', e.target.checked)
                                    }
                                />
                                Kosongkan jam masuk ({row.arrival ?? '—'}) dan
                                pulang ({row.departure ?? '—'}). Jam semula
                                disimpan di riwayat.
                            </label>
                        )
                    )}
                    <label className="block">
                        Keterangan {attending ? '(opsional)' : '(wajib)'}
                        <textarea
                            className={selectStyle}
                            required={!attending}
                            aria-invalid={!!notes}
                            maxLength={2000}
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                        />
                        <span className="text-destructive">{notes}</span>
                    </label>
                    {row.id && (
                        <label className="block">
                            Alasan koreksi
                            <Input
                                required
                                maxLength={1000}
                                aria-invalid={!!reason}
                                value={data.reason}
                                onChange={(e) =>
                                    setData('reason', e.target.value)
                                }
                            />
                            <span className="text-destructive">{reason}</span>
                        </label>
                    )}
                    <Errors errors={generalErrors} />
                    <Button
                        disabled={form.processing || (attending && !cutoff)}
                    >
                        Simpan draf
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Attendance({
    room,
    rooms,
    period,
    date,
    start,
    end,
    cutoff,
    rows,
    actions,
    recap,
}: Props) {
    const [editing, setEditing] = useState<Row | null>(null);
    const [selected, setSelected] = useState<Row[]>([]);
    const [confirming, setConfirming] = useState(false);
    const verify = useForm({
        date,
        items: [] as Pick<Row, 'id' | 'student' | 'version'>[],
    });
    const drafts = rows.filter((r) => r.id && !r.verified);
    const eligible = drafts.filter((r) => r.active);
    const verified = rows.filter((r) => r.verified);
    const canVerify = actions.includes('attendance.verify');
    const name = rooms.find((r) => r.id === room)?.name;
    return (
        <main className={main}>
            <Head title="Presensi harian" />
            <div className="flex flex-wrap justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">Presensi harian</h1>
                    <p className="text-sm text-muted-foreground">
                        {period} · Batas masuk {cutoff ?? 'belum diatur'} WIB
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {canVerify && (
                        <Button asChild variant="outline">
                            <Link href={url(room) + '-queue'}>
                                Antrean verifikasi
                            </Link>
                        </Button>
                    )}
                    {recap && (
                        <Button asChild variant="outline">
                            <Link href={'/attendance-recap?room=' + room}>
                                Rekap periode
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <section className={panel}>
                <div className="flex flex-wrap items-end gap-4 text-sm">
                    <label>
                        Kelas
                        <select
                            className={selectStyle}
                            value={room}
                            onChange={(e) =>
                                router.get(url(Number(e.target.value)), {
                                    date,
                                })
                            }
                        >
                            {rooms.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Tanggal presensi
                        <Input
                            type="date"
                            min={start}
                            max={end}
                            value={date}
                            onChange={(e) => {
                                if (e.target.value && e.target.validity.valid)
                                    router.get(url(room), {
                                        date: e.target.value,
                                    });
                            }}
                        />
                    </label>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                    {[
                        [
                            'Belum tercatat',
                            rows.length - drafts.length - verified.length,
                        ],
                        ['Draf', drafts.length],
                        ['Terverifikasi', verified.length],
                    ].map(([label, n]) => (
                        <div
                            key={label}
                            className="flex items-center justify-between rounded-lg bg-muted px-4 py-2 text-sm"
                        >
                            {label}
                            <strong className="text-xl">{n}</strong>
                        </div>
                    ))}
                </div>
                {rows.some((r) => r.pending) && (
                    <p className="text-sm font-medium text-amber-700 dark:text-amber-400">
                        Lengkapi catatan keterlambatan untuk{' '}
                        {rows
                            .filter((r) => r.pending)
                            .map((r) => r.name)
                            .join(', ')}
                        .
                    </p>
                )}
                {canVerify && eligible.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <label className="text-sm">
                            <input
                                type="checkbox"
                                checked={selected.length === eligible.length}
                                onChange={(e) =>
                                    setSelected(
                                        e.target.checked ? eligible : [],
                                    )
                                }
                            />{' '}
                            Pilih semua draf aktif
                        </label>
                        <Button
                            disabled={!selected.length}
                            onClick={() => {
                                verify.clearErrors();
                                setConfirming(true);
                            }}
                        >
                            Tinjau verifikasi ({selected.length})
                        </Button>
                    </div>
                )}
                {!rows.length ? (
                    <p>Belum ada siswa terdaftar pada tanggal ini.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className={table}>
                            <thead>
                                <tr>
                                    {[
                                        'Siswa / NIS',
                                        'Masuk',
                                        'Pulang',
                                        'Sumber',
                                        'Status',
                                        'Verifikasi',
                                        'Tindakan',
                                    ].map((t) => (
                                        <th key={t}>{t}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.student}>
                                        <td>
                                            <div className="flex items-center gap-2">
                                                {canVerify &&
                                                    r.id &&
                                                    !r.verified &&
                                                    r.active && (
                                                        <input
                                                            type="checkbox"
                                                            aria-label={
                                                                'Pilih ' +
                                                                r.name
                                                            }
                                                            checked={selected.includes(
                                                                r,
                                                            )}
                                                            onChange={(e) =>
                                                                setSelected(
                                                                    e.target
                                                                        .checked
                                                                        ? [
                                                                              ...selected,
                                                                              r,
                                                                          ]
                                                                        : selected.filter(
                                                                              (
                                                                                  s,
                                                                              ) =>
                                                                                  s !==
                                                                                  r,
                                                                          ),
                                                                )
                                                            }
                                                        />
                                                    )}
                                                <div className="min-w-32 font-medium">
                                                    {r.name}
                                                    <p className="font-normal text-muted-foreground">
                                                        {r.nis}
                                                        {!r.active &&
                                                            ' · Nonaktif'}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>{r.arrival ?? '—'}</td>
                                        <td>{r.departure ?? '—'}</td>
                                        <td>
                                            {r.source ? sources[r.source] : '—'}
                                        </td>
                                        <td>
                                            {r.status ? labels[r.status] : '—'}
                                            {r.notes && (
                                                <p className="max-w-60 min-w-32 break-words whitespace-pre-wrap text-muted-foreground">
                                                    {r.notes}
                                                </p>
                                            )}
                                        </td>
                                        <td>
                                            {r.verified
                                                ? 'Terverifikasi'
                                                : r.id
                                                  ? 'Draf'
                                                  : 'Belum tercatat'}
                                        </td>
                                        <td>
                                            {r.verified ? (
                                                'Terkunci'
                                            ) : r.active &&
                                              actions.includes(
                                                  r.id
                                                      ? 'attendance.edit'
                                                      : 'attendance.create',
                                              ) ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setEditing(r)
                                                    }
                                                >
                                                    {r.id ? 'Koreksi' : 'Catat'}
                                                </Button>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <p className="text-sm text-muted-foreground">
                    Data terverifikasi terkunci. Untuk koreksi, hubungi wali
                    kelas atau admin sekolah dengan NIS dan tanggal presensi.
                </p>
            </section>
            {editing && (
                <Editor
                    row={editing}
                    date={date}
                    room={room}
                    cutoff={cutoff}
                    close={() => {
                        setEditing(null);
                        setSelected([]);
                    }}
                />
            )}
            <Dialog
                open={confirming}
                onOpenChange={(v) => {
                    if (verify.processing) return;
                    if (!v && verify.hasErrors) setSelected([]);
                    setConfirming(v);
                }}
            >
                <DialogContent className="max-h-[90dvh] overflow-auto">
                    <DialogHeader>
                        <DialogTitle>
                            Verifikasi {selected.length} draf · {name}
                        </DialogTitle>
                        <DialogDescription>
                            {date} · Data akan dikunci dan masuk ke rekap
                            sekolah serta portal wali.
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="divide-y text-sm">
                        {selected.map((r) => (
                            <li key={r.id} className="py-2">
                                <strong>{r.name}</strong> ({r.nis}) ·{' '}
                                {labels[r.status!]}
                                <div>
                                    {r.arrival ?? '—'} – {r.departure ?? '—'} ·{' '}
                                    {sources[r.source!]}
                                </div>
                                <p className="break-words">{r.notes}</p>
                            </li>
                        ))}
                    </ul>
                    <Errors errors={verify.errors} />
                    <Button
                        disabled={verify.processing}
                        onClick={() => {
                            verify.transform(() => ({
                                date,
                                items: selected.map(
                                    ({ id, student, version }) => ({
                                        id,
                                        student,
                                        version,
                                    }),
                                ),
                            }));
                            verify.post(url(room) + '/verify', {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setConfirming(false);
                                    setSelected([]);
                                    toast.success('Presensi terverifikasi');
                                },
                            });
                        }}
                    >
                        Konfirmasi verifikasi
                    </Button>
                </DialogContent>
            </Dialog>
        </main>
    );
}
