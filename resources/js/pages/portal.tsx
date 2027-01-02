import { Head, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const tabs = {
    attendance: 'Presensi',
    discipline: 'Kedisiplinan',
    messages: 'Pesan',
};
const statuses = {
    present: 'Hadir',
    late: 'Terlambat',
    excused: 'Izin',
    sick: 'Sakit',
    absent: 'Alpa',
};
type Tab = keyof typeof tabs;
type Period = { from: string | null; to: string | null };
type Profile = { id: number; name: string; room: string | null };
type Props = Period & {
    profiles: Profile[];
    student: number | null;
    errors: Record<string, string>;
} & (
        | {
              tab: 'attendance';
              records: {
                  items: { date: string; status: keyof typeof statuses }[];
                  totals: Record<string, number>;
              };
          }
        | {
              tab: 'discipline';
              records: {
                  items: {
                      date: string;
                      category: string;
                      minutes: number | null;
                      summary: string | null;
                  }[];
              };
          }
        | {
              tab: 'messages';
              records: {
                  items: {
                      id: number;
                      date: string;
                      title: string;
                      unread: boolean;
                  }[];
                  detail: { id: number; title: string; message: string } | null;
              };
          }
    );
function displayDate(value: string) {
    const [date, time] = value.split(' ');
    return (
        date.split('-').reverse().join('/') +
        (time ? ' · ' + time + ' WIB' : '')
    );
}

export default function Portal(props: Props) {
    const { profiles, student, tab, from, to, errors } = props;
    const [pending, setPending] = useState<number | null>(null);
    const [denied, setDenied] = useState(false);
    const visit = useRef(0);
    if (denied)
        return (
            <main className="space-y-4 p-6">
                <p>Data anak atau pesan ini tidak lagi tersedia.</p>
                <a href="/portal" className="underline">
                    Muat ulang daftar anak
                </a>
            </main>
        );
    function load(
        id: number,
        next: Tab,
        period: Period = { from, to },
        message?: number,
    ) {
        const current = ++visit.current;
        setPending(id);
        const options = {
            replace: true,
            preserveState: false,
            onHttpException: ({ status }: { status: number }) => {
                if (status === 403 || status === 404) {
                    if (current === visit.current) setDenied(true);
                    return false;
                }
            },
            onFinish: () => {
                if (current === visit.current) setPending(null);
            },
        };
        const dates = { from: period.from || '', to: period.to || '' };
        if (message)
            router.post(
                `/portal/${id}/messages/${message}/read`,
                dates,
                options,
            );
        else
            router.get(
                '/portal',
                { student: id, tab: next, ...dates },
                options,
            );
    }
    return (
        <main className="mx-auto w-full max-w-3xl space-y-5 p-4 sm:p-8">
            <Head title="Portal anak" />
            <h1 className="text-2xl font-semibold">Portal anak</h1>
            {!student ? (
                <p>Belum ada anak yang terhubung. Hubungi admin sekolah.</p>
            ) : (
                <>
                    <label className="block space-y-2 text-sm font-medium">
                        Anak dan kelas
                        <select
                            className="block w-full rounded-lg border bg-background p-3"
                            value={pending ?? student}
                            onChange={(e) => load(Number(e.target.value), tab)}
                        >
                            {profiles.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name} · {p.room ?? 'Belum ada kelas'}
                                </option>
                            ))}
                        </select>
                    </label>
                    {pending ? (
                        <p role="status">Memuat data anak…</p>
                    ) : (
                        <>
                            <nav
                                className="flex flex-wrap gap-1"
                                aria-label="Riwayat anak"
                            >
                                {(Object.keys(tabs) as Tab[]).map((key) => (
                                    <Button
                                        key={key}
                                        size="sm"
                                        aria-current={
                                            key === tab ? 'page' : undefined
                                        }
                                        variant={
                                            key === tab ? 'default' : 'outline'
                                        }
                                        onClick={() => load(student, key)}
                                    >
                                        {tabs[key]}
                                    </Button>
                                ))}
                            </nav>
                            <form
                                className="flex flex-wrap items-end gap-3 rounded-xl border p-3 text-sm"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    const data = new FormData(e.currentTarget);
                                    load(student, tab, {
                                        from: data.get('from') as string,
                                        to: data.get('to') as string,
                                    });
                                }}
                            >
                                <label className="flex-1">
                                    Dari
                                    <Input
                                        type="date"
                                        name="from"
                                        defaultValue={from ?? ''}
                                    />
                                </label>
                                <label className="flex-1">
                                    Sampai
                                    <Input
                                        type="date"
                                        name="to"
                                        defaultValue={to ?? ''}
                                    />
                                </label>
                                <div className="flex gap-2">
                                    <Button>Terapkan</Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() =>
                                            load(student, tab, {
                                                from: null,
                                                to: null,
                                            })
                                        }
                                    >
                                        Reset
                                    </Button>
                                </div>
                                {Object.values(errors ?? {}).map((error) => (
                                    <p
                                        role="alert"
                                        className="w-full text-destructive"
                                        key={error}
                                    >
                                        {error}
                                    </p>
                                ))}
                            </form>
                            <section className="space-y-3">
                                <h2 className="text-lg font-semibold">
                                    {tab === 'attendance'
                                        ? 'Presensi terverifikasi'
                                        : tabs[tab]}
                                </h2>
                                {!props.records.items.length && (
                                    <p className="text-muted-foreground">
                                        Belum ada data untuk periode ini.
                                    </p>
                                )}
                                {props.tab === 'attendance' &&
                                    props.records.items.length > 0 && (
                                        <>
                                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
                                                {Object.entries(statuses).map(
                                                    ([key, label]) => (
                                                        <div
                                                            key={key}
                                                            className="rounded-lg bg-muted p-3 text-sm"
                                                        >
                                                            {label}
                                                            <strong className="block text-xl">
                                                                {props.records
                                                                    .totals[
                                                                    key
                                                                ] ?? 0}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                            {props.records.items.map((row) => (
                                                <div
                                                    key={row.date}
                                                    className="flex justify-between border-b py-3"
                                                >
                                                    {displayDate(row.date)}
                                                    <span>
                                                        {statuses[row.status]}
                                                    </span>
                                                </div>
                                            ))}
                                        </>
                                    )}
                                {props.tab === 'discipline' &&
                                    props.records.items.map((row, i) => (
                                        <article
                                            key={i}
                                            className="space-y-1 rounded-xl border p-4"
                                        >
                                            <p className="text-sm text-muted-foreground">
                                                {displayDate(row.date)}
                                            </p>
                                            <h3 className="font-medium">
                                                {row.minutes === null
                                                    ? 'Pelanggaran'
                                                    : 'Terlambat ' +
                                                      row.minutes +
                                                      ' menit'}{' '}
                                                · {row.category}
                                            </h3>
                                            <p className="text-sm">
                                                {row.summary ||
                                                    'Hubungi sekolah untuk informasi tindak lanjut.'}
                                            </p>
                                        </article>
                                    ))}
                                {props.tab === 'messages' && (
                                    <>
                                        {props.records.items.length > 0 && (
                                            <p className="text-sm text-muted-foreground">
                                                {
                                                    props.records.items.filter(
                                                        (m) => m.unread,
                                                    ).length
                                                }{' '}
                                                belum dibaca
                                            </p>
                                        )}
                                        {props.records.detail && (
                                            <article className="space-y-2 rounded-xl bg-muted p-4 break-words">
                                                <h3 className="font-semibold">
                                                    {props.records.detail.title}
                                                </h3>
                                                <p className="whitespace-pre-line">
                                                    {
                                                        props.records.detail
                                                            .message
                                                    }
                                                </p>
                                                <Button
                                                    size="sm"
                                                    className="mr-2"
                                                    onClick={() =>
                                                        load(
                                                            student,
                                                            'discipline',
                                                            {
                                                                from: null,
                                                                to: null,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Lihat kedisiplinan
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        load(student, tab)
                                                    }
                                                >
                                                    Tutup pesan
                                                </Button>
                                            </article>
                                        )}
                                        {props.records.items.map((row) => (
                                            <button
                                                type="button"
                                                key={row.id}
                                                className="block w-full cursor-pointer rounded-xl border p-4 text-left break-words hover:bg-muted"
                                                onClick={() =>
                                                    load(
                                                        student,
                                                        tab,
                                                        { from, to },
                                                        row.id,
                                                    )
                                                }
                                            >
                                                <span className="block text-sm text-muted-foreground">
                                                    {displayDate(row.date)} ·{' '}
                                                    {row.unread
                                                        ? 'Belum dibaca'
                                                        : 'Dibaca'}
                                                </span>
                                                <strong>{row.title}</strong>
                                            </button>
                                        ))}
                                    </>
                                )}
                            </section>
                        </>
                    )}
                </>
            )}
        </main>
    );
}
