import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { main, panel, table } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import {
    Feedback,
    field,
    groups,
    levels,
    type Category,
} from '@/components/violation';
const base = '/violation-categories';
export default function Categories({ categories }: { categories: Category[] }) {
    const [selected, set] = useState<Category | null>(null);
    const [saved, success] = useState(false);
    return (
        <main className={main}>
            <Head title="Kategori pelanggaran" />
            <h1 className="text-2xl font-semibold">Kategori pelanggaran</h1>
            {saved && <p role="status">Kategori tersimpan.</p>}
            <div className="grid items-start gap-6 lg:grid-cols-[1fr_22rem]">
                <section className={panel + ' overflow-auto'}>
                    <table className={table}>
                        <thead>
                            <tr>
                                <th>Jenis</th>
                                <th>Tingkat</th>
                                <th>Pesan wali</th>
                                <th>Status</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {categories.map((c) => (
                                <tr key={c.id}>
                                    <td>
                                        <strong>
                                            {c.code} · {c.name}
                                        </strong>
                                        <div className="text-muted-foreground">
                                            {groups[c.category_group]} · v
                                            {c.revision}
                                        </div>
                                    </td>
                                    <td>{levels[c.severity_level]}</td>
                                    <td>{c.notify_parent ? 'Ya' : 'Tidak'}</td>
                                    <td>
                                        {c.is_active ? 'Aktif' : 'Nonaktif'}
                                    </td>
                                    <td>
                                        <Button
                                            variant="outline"
                                            onClick={() => {
                                                set(c);
                                                success(false);
                                            }}
                                        >
                                            Ubah
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!categories.length && (
                        <p>
                            Tambahkan kategori pertama untuk memulai pencatatan.
                        </p>
                    )}
                </section>
                <Editor
                    key={selected?.id ?? 'new'}
                    c={selected}
                    done={(ok) => {
                        set(null);
                        success(ok);
                    }}
                />
            </div>
        </main>
    );
}
function Editor({
    c,
    done,
}: {
    c: Category | null;
    done: (ok: boolean) => void;
}) {
    const f = useForm({
        code: c?.code ?? '',
        name: c?.name ?? '',
        category_group: c?.category_group ?? 'uniform',
        severity_level: c?.severity_level ?? 'minor',
        notify_parent: c?.notify_parent ?? false,
        is_active: c?.is_active ?? true,
        default_sanction: c?.default_sanction ?? '',
        revision: c?.revision ?? 1,
    });
    return (
        <form
            className={panel + ' text-sm [&_label]:block'}
            onSubmit={(e) => {
                e.preventDefault();
                const opts = {
                    onSuccess: () => {
                        f.reset();
                        done(true);
                    },
                };
                if (c) f.put(base + '/' + c.id, opts);
                else f.post(base, opts);
            }}
        >
            <h2 className="text-lg font-semibold">
                {c ? 'Ubah kategori' : 'Tambah kategori'}
            </h2>
            {c?.violation_records_exists && (
                <p>
                    Perubahan membuat versi baru. Riwayat lama tetap memakai
                    versi ini.
                </p>
            )}
            <label>
                Kode
                <input
                    required
                    maxLength={30}
                    className={field}
                    value={f.data.code}
                    onChange={(e) => f.setData('code', e.target.value)}
                />
            </label>
            <label>
                Nama
                <input
                    required
                    maxLength={120}
                    className={field}
                    value={f.data.name}
                    onChange={(e) => f.setData('name', e.target.value)}
                />
            </label>
            <label>
                Kelompok
                <select
                    className={field}
                    value={f.data.category_group}
                    onChange={(e) =>
                        f.setData(
                            'category_group',
                            e.target.value as keyof typeof groups,
                        )
                    }
                >
                    {Object.entries(groups).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Tingkat
                <select
                    className={field}
                    value={f.data.severity_level}
                    onChange={(e) =>
                        f.setData(
                            'severity_level',
                            e.target.value as keyof typeof levels,
                        )
                    }
                >
                    {Object.entries(levels).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Saran tindakan (opsional)
                <textarea
                    className={field}
                    maxLength={2000}
                    value={f.data.default_sanction}
                    onChange={(e) =>
                        f.setData('default_sanction', e.target.value)
                    }
                />
            </label>
            <label>
                <input
                    type="checkbox"
                    checked={f.data.notify_parent}
                    onChange={(e) =>
                        f.setData('notify_parent', e.target.checked)
                    }
                />{' '}
                Kirim pesan ke wali utama
            </label>
            <label>
                <input
                    type="checkbox"
                    checked={f.data.is_active}
                    onChange={(e) => f.setData('is_active', e.target.checked)}
                />{' '}
                Aktif
            </label>
            <Feedback errors={f.errors} />
            <div className="flex gap-3">
                <Button disabled={f.processing}>Simpan kategori</Button>
                {c && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => done(false)}
                    >
                        Batal
                    </Button>
                )}
            </div>
        </form>
    );
}
