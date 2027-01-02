import { Link } from '@inertiajs/react';

export const base = '/biometric-devices';
export const table =
    'w-full text-left text-sm [&_td]:px-3 [&_td]:py-3 [&_th]:p-3 [&_th]:font-medium [&_thead]:bg-muted [&_tr]:border-b';
export const panel = 'space-y-4 rounded-xl border p-4 md:p-6';
export const main = 'mx-auto w-full max-w-6xl min-w-0 space-y-6 p-4 md:p-8';
export type Log = {
    id: number;
    source_filename: string | null;
    device: { device_name: string } | null;
    triggered_by: { name: string } | null;
    status: 'successful' | 'partially_failed' | 'failed';
    synced_at: string;
    total_records: number;
    success_records: number;
    skipped_records: number;
    failed_records: number;
};
const states = {
    successful: 'Berhasil',
    partially_failed: 'Sebagian gagal',
    failed: 'Gagal',
};
export function Counts({
    total,
    failed,
    skipped,
}: {
    total: number;
    failed: number;
    skipped: number;
}) {
    return (
        <div className="flex flex-wrap gap-x-5 gap-y-1 text-sm tabular-nums">
            <span>{total} baris</span>
            <span>
                {total - failed} berhasil (termasuk {skipped} dilewati)
            </span>
            <span className={failed ? 'text-destructive' : ''}>
                {failed} gagal
            </span>
        </div>
    );
}
export function Summary({
    log,
    detail = false,
}: {
    log: Log;
    detail?: boolean;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 py-4">
            <div className="min-w-0 space-y-1">
                <p className="font-medium break-all">
                    {log.source_filename ?? 'Proses #' + log.id} ·{' '}
                    {states[log.status]}
                </p>
                <p className="text-sm text-muted-foreground">
                    {new Date(log.synced_at).toLocaleString('id-ID', {
                        timeZone: 'Asia/Jakarta',
                    })}{' '}
                    WIB · {log.device?.device_name ?? 'Tanpa perangkat'} ·{' '}
                    {log.triggered_by?.name ?? '—'}
                </p>
                <Counts
                    total={log.total_records}
                    failed={log.failed_records}
                    skipped={log.skipped_records}
                />
            </div>
            {!detail && (
                <Link
                    className="text-sm underline"
                    href={base + '/imports/' + log.id}
                >
                    Lihat hasil
                </Link>
            )}
        </div>
    );
}
