import { Head, Link, useForm } from '@inertiajs/react';
import { main, panel } from '@/components/import-summary';
import { Button } from '@/components/ui/button';
import {
    Feedback,
    field,
    levels,
    statuses,
    stamp,
    type Case,
} from '@/components/violation';
type Props = {
    room: { id: number; name: string };
    record: Case & {
        description: string;
        location: string | null;
        follow_up_action: string | null;
        approved_parent_summary: string | null;
        recorded_by: { name: string };
        created_at: string;
    };
    result: string | null;
    canGuide: boolean;
    actions: {
        name: string;
        from_status: keyof typeof statuses;
        to_status: keyof typeof statuses;
        action: string;
        created_at: string;
    }[];
};
export default function Detail({
    room,
    record: r,
    actions,
    result,
    canGuide,
}: Props) {
    const url = '/classes/' + room.id + '/violations';
    const start = r.status === 'recorded';
    const f = useForm({ action: '' });
    return (
        <main className={main + ' wrap-anywhere'}>
            <Head title="Detail pelanggaran" />
            <Link className="text-sm underline" href={url}>
                Pelanggaran · {room.name}
            </Link>
            {result && (
                <p className="rounded-lg bg-muted p-4" role="status">
                    {result}
                </p>
            )}
            <header>
                <h1 className="text-2xl font-semibold">
                    {r.student.full_name} · {r.student.student_number}
                </h1>
                <p>
                    {r.violation_category.name} ·{' '}
                    {levels[r.violation_category.severity_level]} ·{' '}
                    {statuses[r.status]}
                </p>
            </header>
            <div className="grid items-start gap-6 md:grid-cols-2">
                <section className={panel + ' whitespace-pre-wrap'}>
                    <h2 className="text-lg font-semibold">Kejadian</h2>
                    <p>
                        {stamp(r.incident_datetime)}{' '}
                        {r.location && ' · ' + r.location}
                    </p>
                    <h3 className="font-semibold">Kronologi internal</h3>
                    <p>{r.description}</p>
                    <h3 className="font-semibold">Tindakan awal internal</h3>
                    <p>{r.follow_up_action || '—'}</p>
                    <div className="rounded-lg bg-muted p-4">
                        <h3 className="font-semibold">
                            Ringkasan untuk portal wali
                        </h3>
                        <p>{r.approved_parent_summary || '—'}</p>
                    </div>
                </section>
                <section className={panel}>
                    <h2 className="text-lg font-semibold">Riwayat pembinaan</h2>
                    <p>
                        Tercatat · {r.recorded_by.name}
                        <br />
                        {stamp(r.created_at)}
                    </p>
                    {actions.map((a) => (
                        <div
                            key={a.to_status}
                            className="space-y-2 border-t pt-4"
                        >
                            <strong>
                                {statuses[a.from_status]} →{' '}
                                {statuses[a.to_status]}
                            </strong>
                            <p className="text-sm text-muted-foreground">
                                {a.name} · {stamp(a.created_at)}
                            </p>
                            <p className="whitespace-pre-wrap">{a.action}</p>
                        </div>
                    ))}
                    {r.status === 'resolved' ? (
                        <p>Kasus selesai dan terkunci.</p>
                    ) : (
                        canGuide && (
                            <form
                                className="space-y-4 border-t pt-4"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    f.transform((data) => ({
                                        ...data,
                                        status: start
                                            ? 'under_guidance'
                                            : 'resolved',
                                    }));
                                    f.patch(url + '/' + r.id, {
                                        onSuccess: () => f.reset(),
                                    });
                                }}
                            >
                                <label>
                                    {start
                                        ? 'Rencana tindakan'
                                        : 'Hasil pembinaan'}{' '}
                                    (internal)
                                    <textarea
                                        className={field}
                                        required
                                        rows={4}
                                        maxLength={2000}
                                        value={f.data.action}
                                        onChange={(e) =>
                                            f.setData('action', e.target.value)
                                        }
                                    />
                                </label>
                                <Feedback errors={f.errors} />
                                <Button disabled={f.processing}>
                                    {start
                                        ? 'Mulai pembinaan'
                                        : 'Selesaikan kasus'}
                                </Button>
                            </form>
                        )
                    )}
                </section>
            </div>
        </main>
    );
}
