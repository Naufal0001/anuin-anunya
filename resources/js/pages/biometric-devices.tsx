import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Upload } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    base,
    Counts,
    main,
    panel,
    Summary,
    table,
} from '@/components/import-summary';
import type { Log } from '@/components/import-summary';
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

type Device = {
    id: number;
    device_code: string;
    device_name: string;
    brand_model: string | null;
    location: string | null;
    ip_address: string | null;
    port: number | null;
    connection_status: 'offline' | 'online' | 'error';
    is_active: boolean;
};
type Preview = {
    filename: string;
    token: string;
    device: string | null;

    rows: {
        line: number;
        name: string | null;
        date: string;
        arrival: string;
        departure: string;
        cutoff: string | null;
        status: string;
        error: string | null;
        skipped: boolean;
    }[];
};
type Props = {
    devices: Device[];
    preview: Preview | null;
    expired: boolean;
    period: {
        name: string;
        semester: string;
        start_date: string;
        end_date: string;
    } | null;
    logs: {
        data: Log[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    errors: Record<string, string>;
};
const fields = [
    ['device_code', 'Kode perangkat', 50],
    ['device_name', 'Nama perangkat', 100],
    ['brand_model', 'Merek / model', 100],
    ['location', 'Lokasi', 100],
    ['ip_address', 'Alamat IP', 45],
    ['port', 'Port', 5],
] as const;

function Editor({
    device,
    close,
}: {
    device: Device | null;
    close: () => void;
}) {
    const form = useForm({
        device_code: device?.device_code ?? '',
        device_name: device?.device_name ?? '',
        brand_model: device?.brand_model ?? '',
        location: device?.location ?? '',
        ip_address: device?.ip_address ?? '',
        port: String(device?.port ?? ''),
        is_active: device?.is_active ?? true,
    });
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {device ? 'Ubah perangkat' : 'Tambah perangkat'}
                    </DialogTitle>
                    <DialogDescription>
                        Kode dan nama wajib diisi. Alamat IP dan port hanya
                        untuk pendataan.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const options = {
                            onSuccess: () => {
                                close();
                                toast.success('Perangkat disimpan.');
                            },
                        };
                        if (device) form.put(base + '/' + device.id, options);
                        else form.post(base, options);
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {fields.map(([key, label, max]) => (
                            <label key={key} className="space-y-1 text-sm">
                                {label}
                                <Input
                                    required={
                                        key === 'device_code' ||
                                        key === 'device_name'
                                    }
                                    maxLength={max}
                                    value={form.data[key]}
                                    onChange={(e) =>
                                        form.setData(key, e.target.value)
                                    }
                                />
                                <span className="text-destructive">
                                    {form.errors[key]}
                                </span>
                            </label>
                        ))}
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(e) =>
                                form.setData('is_active', e.target.checked)
                            }
                        />
                        Perangkat aktif
                    </label>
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

function Review({ preview }: { preview: Preview }) {
    const form = useForm({ token: preview.token });
    const failed = preview.rows.filter((r) => r.error).length;
    const skipped = preview.rows.filter((r) => r.skipped).length;
    const [onlyErrors, setOnlyErrors] = useState(false);
    return (
        <section className={panel}>
            <h2 className="text-lg font-semibold break-all">
                Pratinjau · {preview.filename}
            </h2>
            <p className="text-sm">
                {preview.device ?? 'Tanpa perangkat'} · Jadwal sesuai tanggal
                (WIB) · Berlaku 15 menit
            </p>
            <Counts
                total={preview.rows.length}
                failed={failed}
                skipped={skipped}
            />
            {failed > 0 && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={onlyErrors}
                        onChange={(e) => setOnlyErrors(e.target.checked)}
                    />
                    Hanya baris gagal
                </label>
            )}
            <div className="max-h-96 overflow-auto">
                <table className={table}>
                    <thead className="sticky top-0">
                        <tr>
                            {[
                                'Baris',
                                'Siswa',
                                'Tanggal',
                                'Masuk',
                                'Pulang',
                                'Hasil',
                            ].map((t) => (
                                <th key={t}>{t}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {preview.rows
                            .filter((r) => !onlyErrors || r.error)
                            .map((r) => (
                                <tr key={r.line}>
                                    <td>{r.line}</td>
                                    <td>{r.name ?? '—'}</td>
                                    <td className="whitespace-nowrap">
                                        {r.date}
                                    </td>
                                    <td>
                                        {r.arrival}
                                        {r.cutoff && (
                                            <small className="block">
                                                Batas {r.cutoff}
                                            </small>
                                        )}
                                    </td>
                                    <td>{r.departure || '—'}</td>
                                    <td
                                        className={
                                            r.error
                                                ? 'min-w-44 text-destructive'
                                                : ''
                                        }
                                    >
                                        {r.error ??
                                            (r.skipped
                                                ? 'Dilewati · identik'
                                                : r.status === 'late'
                                                  ? 'Draf terlambat'
                                                  : 'Draf hadir')}
                                    </td>
                                </tr>
                            ))}
                    </tbody>
                </table>
            </div>
            <p className="text-sm">
                Konfirmasi untuk mencatat hasil proses dan menyimpan{' '}
                {preview.rows.length - failed - skipped} draf baru untuk
                verifikasi.
            </p>
            <div className="flex flex-wrap gap-2">
                <Button
                    disabled={form.processing}
                    onClick={() => form.post(base + '/confirm')}
                >
                    Konfirmasi impor
                </Button>
                <Button
                    disabled={form.processing}
                    variant="outline"
                    onClick={() => form.delete(base + '/preview')}
                >
                    Batalkan
                </Button>
            </div>
        </section>
    );
}

export default function Devices({
    devices,
    logs,
    preview,
    period,
    expired,
    errors,
}: Props) {
    const [edit, setEdit] = useState<Device | null | undefined>();
    const upload = useForm({ file: null as File | null, device_id: '' });
    return (
        <main className={main}>
            <Head title="Perangkat biometrik" />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">Perangkat biometrik</h1>
                {!preview && (
                    <Button onClick={() => setEdit(null)}>
                        <Plus />
                        Tambah perangkat
                    </Button>
                )}
            </div>
            {expired && (
                <p role="alert">
                    Pratinjau tidak tersedia. Unggah ulang berkas.
                </p>
            )}
            {edit === undefined &&
                Object.values(errors).map((msg) => (
                    <p
                        role="alert"
                        className="text-sm text-destructive"
                        key={msg}
                    >
                        {msg}
                    </p>
                ))}
            {preview ? (
                <Review key={preview.token} preview={preview} />
            ) : (
                <>
                    <section className={panel}>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-semibold">
                                Impor presensi
                            </h2>
                            <a
                                href={base + '/template'}
                                className="text-sm underline"
                            >
                                Unduh templat CSV
                            </a>
                        </div>
                        {period ? (
                            <>
                                <p className="text-sm">
                                    {period.name} ·{' '}
                                    {period.semester === 'odd'
                                        ? 'Ganjil'
                                        : 'Genap'}{' '}
                                    · {period.start_date.slice(0, 10)} hingga{' '}
                                    {period.end_date.slice(0, 10)}
                                </p>
                                <form
                                    className="grid items-end gap-3 md:grid-cols-[1fr_1fr_auto]"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        upload.post(base + '/preview', {
                                            onSuccess: () => upload.reset(),
                                        });
                                    }}
                                >
                                    <label className="min-w-0 space-y-2 text-sm">
                                        Sumber
                                        <select
                                            className="block h-9 w-full rounded-md border bg-background px-2"
                                            value={upload.data.device_id}
                                            onChange={(e) =>
                                                upload.setData(
                                                    'device_id',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Tanpa perangkat
                                            </option>
                                            {devices
                                                .filter((d) => d.is_active)
                                                .map((d) => (
                                                    <option
                                                        key={d.id}
                                                        value={d.id}
                                                    >
                                                        {d.device_code} ·{' '}
                                                        {d.device_name}
                                                    </option>
                                                ))}
                                        </select>
                                    </label>
                                    <label className="min-w-0 space-y-2 text-sm">
                                        Berkas CSV
                                        <Input
                                            type="file"
                                            required
                                            accept=".csv"
                                            onChange={(e) =>
                                                upload.setData(
                                                    'file',
                                                    e.target.files?.[0] ?? null,
                                                )
                                            }
                                        />
                                    </label>
                                    <Button disabled={upload.processing}>
                                        <Upload />
                                        Pratinjau
                                    </Button>
                                </form>
                                <p className="text-sm text-muted-foreground">
                                    CSV UTF-8 dengan pemisah koma, maksimal 1 MB
                                    dan 1.000 baris. Isi NIS atau ID mesin,
                                    tanggal YYYY-MM-DD dan jam masuk HH:mm WIB.
                                    Jam pulang opsional. Pertahankan angka nol
                                    di awal pengenal.
                                </p>
                            </>
                        ) : (
                            <Link className="underline" href="/academic-years">
                                Aktifkan semester untuk mulai mengimpor.
                            </Link>
                        )}
                    </section>
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">
                            Daftar perangkat
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Impor CSV dapat dilakukan saat luring dan tidak
                            mengubah status koneksi.
                        </p>
                        {devices.length === 0 ? (
                            <p>Belum ada perangkat terdaftar.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className={table}>
                                    <thead>
                                        <tr>
                                            {[
                                                'Perangkat',
                                                'Merek / model',
                                                'Lokasi',
                                                'Status',
                                                'Koneksi',
                                                'Tindakan',
                                            ].map((t) => (
                                                <th key={t}>{t}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {devices.map((d) => (
                                            <tr key={d.id}>
                                                <td>
                                                    <strong>
                                                        {d.device_name}
                                                    </strong>
                                                    <div className="text-muted-foreground">
                                                        {d.device_code}
                                                    </div>
                                                </td>
                                                <td>{d.brand_model ?? '—'}</td>
                                                <td>{d.location ?? '—'}</td>
                                                <td>
                                                    {d.is_active
                                                        ? 'Aktif'
                                                        : 'Nonaktif'}
                                                </td>
                                                <td>
                                                    {
                                                        {
                                                            offline: 'Luring',
                                                            online: 'Daring',
                                                            error: 'Gangguan',
                                                        }[d.connection_status]
                                                    }
                                                </td>
                                                <td>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEdit(d)
                                                        }
                                                    >
                                                        Ubah
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">
                            Riwayat proses
                        </h2>
                        <div className="divide-y">
                            {logs.data.length === 0
                                ? 'Belum ada proses.'
                                : logs.data.map((log) => (
                                      <Summary key={log.id} log={log} />
                                  ))}
                        </div>
                        <div className="flex gap-4 text-sm underline">
                            {logs.prev_page_url && (
                                <Link href={logs.prev_page_url} preserveScroll>
                                    Sebelumnya
                                </Link>
                            )}
                            {logs.next_page_url && (
                                <Link href={logs.next_page_url} preserveScroll>
                                    Berikutnya
                                </Link>
                            )}
                        </div>
                    </section>
                    {edit !== undefined && (
                        <Editor
                            device={edit}
                            close={() => setEdit(undefined)}
                        />
                    )}
                </>
            )}
        </main>
    );
}
