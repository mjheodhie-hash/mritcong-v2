import { Head } from '@inertiajs/react';
import { Homepage, type HomepageProps } from '@/components/homepage';

// Keep this module as its own lazy Inertia page entry.
export default function Welcome(props: HomepageProps) {
    return <><Head title="Home"/><Homepage {...props}/></>;
}
