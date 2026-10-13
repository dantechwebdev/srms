import { Head, Link } from '@inertiajs/react'

/**
 * The school's own public homepage. Deliberately does NOT use AdminLayout
 * — no sidebar, no auth-gated nav, since this page is reachable by anyone,
 * logged in or not. A single "Staff / Parent Login" link is the only way
 * in from here.
 */
export default function PublicWebsite({ school, news }) {
    return (
        <>
            <Head title={school.school_name} />
            <div className="min-h-screen bg-white text-slate-800">
                <header className="border-b border-slate-100">
                    <div className="max-w-5xl mx-auto px-6 py-5 flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            {school.logo_path && <img src={`/storage/${school.logo_path}`} alt="" className="w-10 h-10 rounded object-cover" />}
                            <span className="font-semibold text-lg">{school.school_name}</span>
                        </div>
                        <Link href="/login" className="text-sm font-medium text-blue-700 hover:underline">Staff / Parent Login</Link>
                    </div>
                </header>

                <section className="bg-blue-700 text-white">
                    <div className="max-w-5xl mx-auto px-6 py-16 text-center">
                        <h1 className="text-3xl sm:text-4xl font-bold">{school.school_name}</h1>
                        {school.motto && <p className="mt-2 text-blue-100 italic">{school.motto}</p>}
                        {school.tagline && <p className="mt-4 text-lg text-blue-50 max-w-2xl mx-auto">{school.tagline}</p>}
                    </div>
                </section>

                {school.about && (
                    <section className="max-w-3xl mx-auto px-6 py-14">
                        <h2 className="text-xl font-semibold mb-4">About Us</h2>
                        <p className="text-slate-600 leading-relaxed whitespace-pre-line">{school.about}</p>
                    </section>
                )}

                {school.admissions && (
                    <section className="bg-slate-50 border-y border-slate-100">
                        <div className="max-w-3xl mx-auto px-6 py-14">
                            <h2 className="text-xl font-semibold mb-4">Admissions</h2>
                            <p className="text-slate-600 leading-relaxed whitespace-pre-line">{school.admissions}</p>
                        </div>
                    </section>
                )}

                {news.length > 0 && (
                    <section className="max-w-3xl mx-auto px-6 py-14">
                        <h2 className="text-xl font-semibold mb-6">Announcements</h2>
                        <div className="space-y-6">
                            {news.map((item, i) => (
                                <div key={i} className="border-b border-slate-100 pb-6 last:border-0">
                                    <p className="font-medium text-slate-800">{item.title}</p>
                                    <p className="text-sm text-slate-500 mt-1">{item.body}</p>
                                    {item.published_at && (
                                        <p className="text-xs text-slate-400 mt-2">{new Date(item.published_at).toLocaleDateString('en-NG')}</p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                <footer className="border-t border-slate-100 bg-slate-50">
                    <div className="max-w-5xl mx-auto px-6 py-8 text-sm text-slate-500 grid sm:grid-cols-3 gap-2">
                        {school.address && <p>{school.address}</p>}
                        {school.phone && <p>{school.phone}</p>}
                        {school.email && <p>{school.email}</p>}
                    </div>
                </footer>
            </div>
        </>
    )
}
