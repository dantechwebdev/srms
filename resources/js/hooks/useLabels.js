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

/**
 * Level-aware learner terminology from the shared Inertia `module`
 * payload (server-derived from the authenticated account's module):
 * pupil/pupils for Nursery + Primary, student/students for Secondary.
 * When no module is known (public pages, PIN portal) the neutral
 * learner/learners is used rather than guessing.
 */
export function useLearnerTerms() {
    const { module: levelModule } = usePage().props
    return {
        term:   levelModule?.learner_term ?? 'learner',
        terms:  levelModule?.learner_term_plural ?? 'learners',
        label:  levelModule?.learner_label ?? 'Learner',
        labels: levelModule?.learner_label_plural ?? 'Learners',
        module: levelModule ?? null,
    }
}
