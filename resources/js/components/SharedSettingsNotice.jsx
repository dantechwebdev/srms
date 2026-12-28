/**
 * Read-only notice for shared installation settings (school identity,
 * website, provider access, mail) when the signed-in administrator's
 * module does not own them. Ownership sits with the first module set
 * up on the installation; other modules see the values but cannot
 * change them. Renders nothing for the owning module.
 */
export default function SharedSettingsNotice({ sharedSettings }) {
    if (!sharedSettings || sharedSettings.can_manage) return null

    return (
        <div role="note" className="px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-900">
            <p className="font-medium">Read-only for your module</p>
            <p className="mt-1">
                {sharedSettings.notice
                    ?? 'These shared school settings are managed by another module on this installation.'}
            </p>
        </div>
    )
}
