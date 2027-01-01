import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

const relationships = { father: 'Ayah', mother: 'Ibu', guardian: 'Wali' };
type Account = { id: number; name: string; email: string };
type Relation = {
    id: number;
    account: Account;
    relationship: keyof typeof relationships;
    is_primary_contact: boolean;
    active: boolean;
};
type Props = {
    student: {
        id: number;
        full_name: string;
        student_number: string;
        room: string | null;
    };
    links: Relation[];
    search: string;
    accounts: Account[];
};

export default function StudentParents({
    student,
    links,
    search,
    accounts,
}: Props) {
    const url = `/students/${student.id}/parents`;
    const [query, setQuery] = useState(search);
    const [selection, setSelection] = useState<{
        account: Account;
        link?: Relation;
        remove?: boolean;
    } | null>(null);
    const form = useForm({
        parent_user_id: 0,
        relationship: 'guardian',
        is_primary_contact: false,
        confirmed: false,
    });
    const primary = links.filter((l) => l.is_primary_contact && l.active);
    function choose(account: Account, link?: Relation, remove = false) {
        form.clearErrors();
        form.setData({
            parent_user_id: account.id,
            relationship: link?.relationship ?? 'guardian',
            is_primary_contact: link?.is_primary_contact ?? false,
            confirmed: remove,
        });
        setSelection({ account, link, remove });
    }
    function save() {
        if (!selection) return;
        const { link, remove } = selection;
        const options = {
            onSuccess: () => {
                setSelection(null);
                setQuery('');
                toast.success(
                    remove ? 'Akses wali dicabut.' : 'Hubungan wali disimpan.',
                );
            },
        };
        if (remove && link) form.delete(url + '/' + link.id, options);
        else if (link) form.put(url + '/' + link.id, options);
        else form.post(url, options);
    }
    return (
        <main className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-8">
            <Head title="Wali siswa" />
            <Link className="text-sm underline" href="/students">
                ← Data siswa
            </Link>
            <header>
                <h1 className="text-2xl font-semibold">{student.full_name}</h1>
                <p className="text-muted-foreground">
                    NIS {student.student_number} ·{' '}
                    {student.room ?? 'Belum ada kelas'}
                </p>
            </header>
            <section className="space-y-3">
                <h2 className="font-semibold">
                    Wali terhubung ({links.length})
                </h2>
                {primary.length !== 1 && (
                    <p
                        role="status"
                        className="rounded-lg border border-amber-400 bg-amber-400/10 p-3 text-sm"
                    >
                        {primary.length
                            ? 'Kontak utama ganda. Pilih satu wali utama.'
                            : 'Belum ada kontak utama aktif. Pesan sekolah belum memiliki penerima.'}
                    </p>
                )}
                {links.map((l) => (
                    <div
                        key={l.id}
                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                    >
                        <div className="min-w-0 break-words">
                            <p className="font-medium">
                                {l.account.name} ·{' '}
                                {relationships[l.relationship]}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {l.account.email}
                            </p>
                            <p className="mt-1 text-sm">
                                {!l.active
                                    ? 'Akun wali tidak aktif'
                                    : l.is_primary_contact
                                      ? 'Kontak utama'
                                      : 'Akses portal'}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {l.active && (
                                <Button
                                    variant="outline"
                                    onClick={() => choose(l.account, l)}
                                >
                                    Ubah
                                </Button>
                            )}
                            <Button
                                variant="destructive"
                                onClick={() => choose(l.account, l, true)}
                            >
                                Cabut
                            </Button>
                        </div>
                    </div>
                ))}
            </section>
            <section className="space-y-3">
                <h2 className="font-semibold">Tautkan wali</h2>
                <form
                    className="flex items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(url, { q: query });
                    }}
                >
                    <label className="min-w-0 flex-1 space-y-2 text-sm">
                        Nama atau email akun wali aktif
                        <Input
                            required
                            maxLength={120}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                        />
                    </label>
                    <Button>Cari</Button>
                </form>
                {search && !accounts.length && (
                    <p>Tidak ada akun wali aktif yang cocok.</p>
                )}
                {accounts.map((a) => (
                    <div
                        key={a.id}
                        className="flex flex-wrap items-center justify-between gap-2 border-b py-3"
                    >
                        <div className="min-w-0 break-words">
                            {a.name}
                            <p className="text-sm text-muted-foreground">
                                {a.email}
                            </p>
                        </div>
                        {links.some((l) => l.account.id === a.id) ? (
                            <span>Sudah tertaut</span>
                        ) : (
                            <Button variant="outline" onClick={() => choose(a)}>
                                Pilih
                            </Button>
                        )}
                    </div>
                ))}
                {accounts.length === 20 && (
                    <p>
                        20 hasil pertama. Perjelas nama atau email untuk
                        mempersempit pencarian.
                    </p>
                )}
            </section>
            <Dialog
                open={!!selection}
                onOpenChange={(open) => {
                    if (!open && !form.processing) setSelection(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {selection?.remove
                                ? 'Cabut akses wali?'
                                : 'Tinjau hubungan wali'}
                        </DialogTitle>
                        <DialogDescription className="break-words">
                            {selection?.account.name} (
                            {selection?.account.email}) · {student.full_name} (
                            {student.student_number})
                        </DialogDescription>
                    </DialogHeader>
                    {selection?.remove ? (
                        <p>
                            Wali ini akan kehilangan akses ke riwayat dan pesan
                            anak ini. Pengiriman tertunda akan dihentikan. Akses
                            anak lain tetap berlaku.
                        </p>
                    ) : (
                        <>
                            <label className="space-y-2">
                                Hubungan
                                <select
                                    className="block w-full rounded-md border bg-background p-2"
                                    value={form.data.relationship}
                                    onChange={(e) =>
                                        form.setData(
                                            'relationship',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {Object.entries(relationships).map(
                                        ([key, name]) => (
                                            <option key={key} value={key}>
                                                {name}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.is_primary_contact}
                                    onChange={(e) =>
                                        form.setData(
                                            'is_primary_contact',
                                            e.target.checked,
                                        )
                                    }
                                />
                                Kontak utama
                            </label>
                            <p className="rounded-lg bg-muted p-3 text-sm">
                                {form.data.is_primary_contact
                                    ? 'Wali ini akan menerima pesan berikutnya. ' +
                                      (primary.some(
                                          (p) => p.id !== selection?.link?.id,
                                      )
                                          ? 'Kontak utama sebelumnya tetap bisa melihat riwayat, tetapi pengiriman tertunda untuknya dihentikan.'
                                          : '')
                                    : 'Wali dapat membaca riwayat anak tanpa menerima pesan baru.'}
                            </p>
                        </>
                    )}
                    {Object.values(form.errors).map((error) => (
                        <p
                            key={error}
                            role="alert"
                            className="text-destructive"
                        >
                            {error}
                        </p>
                    ))}
                    <DialogFooter>
                        <Button
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => setSelection(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            variant={
                                selection?.remove ? 'destructive' : 'default'
                            }
                            disabled={form.processing}
                            onClick={save}
                        >
                            {selection?.remove ? 'Cabut akses' : 'Simpan'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </main>
    );
}
