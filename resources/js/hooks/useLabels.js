import { usePage } from '@inertiajs/react'

/**
 * School-facing terminology, configured under Settings → Terminology and
 * shared on every page by HandleInertiaRequests. Presentation only: the
 * underlying concepts (class / arm / term / session) never change, so there
 * is exactly one code path no matter what a school chooses to call them.
 */
export function useLabels() {
    const { labels } = usePage().props
    return {
        class:   labels?.class   ?? 'Class',
        stream:  labels?.stream  ?? 'Arm',
        term:    labels?.term    ?? 'Term',
        session: labels?.session ?? 'Session',
    }
}
