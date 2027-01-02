import { Head, Link, router, useForm } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { main, panel } from '@/components/import-summary';
import { Button } from '@/components/ui/button';

const base = '/parent-notifications';
const labels = {
    failed: 'Gagal',
    queued: 'Dalam antrean',
    sent: 'Terkirim',
    read: 'Dibaca',
};
type Status = keyof typeof labels;
type Message = {
    id: number;
    title: string;
    delivery_status: Status;
    attempt: number;
    failure_reason: string | null;
    created_at: string;
    sent_at: string | null;
    read_at: string | null;
    student: { id: number; student_number: string; full_name: string };
    recipient: string | null;
    contact: { id: number; name: string } | null;
    incident: number | null;
};
type Props = {
    errors: Record<string, string>;
    messages: {
        data: Message[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    counts: Partial<Record<Status, number>>;
    status: Status | null;
    result: string | null;
};
const date = (value: string) =>
    new Date(value).toLocaleString('id-ID', {
        timeZone: 'Asia/Jakarta',
        dateStyle: 'medium',
        timeStyle: 'short',
    }) + ' WIB';

function Retry({ message: m }: { message: Message }) {
    const form = useForm({ contact: m.contact?.id, attempt: m.attempt });
    return (
        <div className="space-y-2 border-t pt-3 text-sm">
            <p className="text-destructive">
                {m.failure_reason ?? 'Pengiriman gagal.'}
            </p>
            <div className="flex flex-wrap items-center gap-4">
                <Link
                    className="underline underline-offset-4"
                    href={`/students/${m.student.id}/parents`}
                >
                    Periksa kontak wali
                </Link>
                {m.contact && m.incident ? (
                    <Button
                        size="sm"
                        disabled={form.processing}
                        onClick={() => {
                            if (
                                window.confirm(
                                    `Kirim pemberitahuan untuk ${m.student.full_name} kepada wali utama ${m.contact?.name} (akun #${m.contact?.id})?`,
                                )
                            )
                                form.post(`${base}/${m.id}/retry`, {
                                    preserveScroll: true,
                                });
                        }}
                    >
                        Kirim ke {m.contact.name}
                    </Button>
                ) : (
                    <span>
                        {m.incident
                            ? 'Tetapkan satu wali utama aktif untuk mengirim.'
                            : 'Referensi kejadian tidak tersedia.'}
                    </span>
                )}
            </div>
        </div>
    );
}
export default function Notifications({
    messages,
    counts,
    status,
    result,
    errors,
}: Props) {
    return (
        <main className={main}>
            <Head title="Pemberitahuan wali" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Pemberitahuan wali
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Pantau pengiriman pesan ke portal anak.
                    </p>
                </div>
                <Button variant="outline" onClick={() => router.reload()}>
                    <RefreshCw />
                    Muat ulang
                </Button>
            </header>
            <nav
                className="flex flex-wrap gap-2"
                aria-label="Status pengiriman"
            >
                {[null, ...(Object.keys(labels) as Status[])].map((key) => (
                    <Link
                        key={key ?? 'all'}
                        href={key ? base + '?status=' + key : base}
                        aria-current={status === key ? 'page' : undefined}
                        className="rounded-lg border px-3 py-2 text-sm hover:bg-muted aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
                    >
                        {key
                            ? labels[key] + ' · ' + (counts[key] ?? 0)
                            : 'Semua'}
                    </Link>
                ))}
            </nav>
            {result && <p role="status">{result}</p>}
            {Object.values(errors).map((error) => (
                <p role="alert" className="text-destructive" key={error}>
                    {error}
                </p>
            ))}
            {!messages.data.length && (
                <p className={panel}>
                    Tidak ada pemberitahuan untuk pilihan ini.
                </p>
            )}
            {messages.data.map((m) => (
                <article key={m.id} className={panel}>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 className="font-semibold">
                                {m.student.full_name} ·{' '}
                                {m.student.student_number}
                            </h2>
                            <p className="text-sm">
                                {m.title} #{m.incident} · {date(m.created_at)}
                            </p>
                        </div>
                        <strong
                            className={
                                'rounded-md bg-muted px-3 py-1 text-sm ' +
                                (m.delivery_status === 'failed'
                                    ? 'text-destructive'
                                    : '')
                            }
                        >
                            {labels[m.delivery_status]}
                        </strong>
                    </div>
                    <div className="flex flex-wrap gap-x-6 gap-y-1 text-sm text-muted-foreground">
                        <span>
                            Penerima · {m.recipient ?? 'Belum ditentukan'}
                        </span>
                        <span>Percobaan · {m.attempt}</span>
                        {m.sent_at && <span>Terkirim · {date(m.sent_at)}</span>}
                        {m.read_at && <span>Dibaca · {date(m.read_at)}</span>}
                    </div>
                    {m.delivery_status === 'failed' && (
                        <Retry
                            key={m.contact?.id + '-' + m.attempt}
                            message={m}
                        />
                    )}
                </article>
            ))}
            <nav className="flex gap-5 text-sm underline">
                {messages.prev_page_url && (
                    <Link href={messages.prev_page_url}>Sebelumnya</Link>
                )}
                {messages.next_page_url && (
                    <Link href={messages.next_page_url}>Berikutnya</Link>
                )}
            </nav>
        </main>
    );
}
