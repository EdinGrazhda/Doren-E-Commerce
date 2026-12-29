import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AdminLayout from '@/layouts/admin-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { startVisitCounter } from '@/lib/visit-counter';

const appName = 'Doren';

startVisitCounter();

createInertiaApp({
    serverHead: 'head',
    title: (title) =>
        title
            ? title.includes(appName)
                ? title
                : `${title} | ${appName}`
            : appName,
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name === 'cart':
            case name === 'checkout':
            case name.startsWith('checkout/'):
            case name.startsWith('products/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('settings/'):
                return [AdminLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
