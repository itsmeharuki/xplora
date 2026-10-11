import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { IconContext } from '@phosphor-icons/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import NavigationProgress from '@/components/NavigationProgress';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx', {
    eager: true,
});

createInertiaApp({
    resolve: (name) => {
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <IconContext.Provider value={{ weight: 'duotone' }}>
                <App {...props} />
                {/* Top progress bar during Inertia navigations */}
                <NavigationProgress />
            </IconContext.Provider>,
        );
    },
});
