import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    ChartColumn,
    CalendarDays,
    Clock3,
    ClipboardList,
    Users,
    LayoutGrid,
    School,
    GraduationCap,
    Fingerprint,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { role, landing, canOpenReports } = usePage().props.auth;
    const mainNavItems: NavItem[] = [
        {
            title:
                role === 'orang_tua'
                    ? 'Portal anak'
                    : landing === '/dashboard'
                      ? 'Dashboard'
                      : 'Akses akun',
            href: landing,
            icon: LayoutGrid,
        },
    ];
    if (canOpenReports)
        mainNavItems.push({
            title: 'Laporan dan riwayat',
            href: '/reports',
            icon: ChartColumn,
        });
    if (role === 'admin')
        mainNavItems.push(
            {
                title: 'Tahun ajaran',
                href: '/academic-years',
                icon: CalendarDays,
            },
            {
                title: 'Aturan keterlambatan',
                href: '/tardiness-settings',
                icon: Clock3,
            },
            {
                title: 'Kategori pelanggaran',
                href: '/violation-categories',
                icon: ClipboardList,
            },
            {
                title: 'Pemberitahuan wali',
                href: '/parent-notifications',
                icon: Bell,
            },
            {
                title: 'Kelas dan wali kelas',
                href: '/classes',
                icon: School,
            },
            {
                title: 'Data siswa',
                href: '/students',
                icon: GraduationCap,
            },
            {
                title: 'Perangkat biometrik',
                href: '/biometric-devices',
                icon: Fingerprint,
            },
            {
                title: 'Akun dan izin',
                href: '/accounts',
                icon: Users,
            },
        );
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={landing}
                                prefetch={role !== 'orang_tua'}
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
