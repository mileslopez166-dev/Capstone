<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if (auth()->user()?->role === 'teacher') data-teacher-ui-key="pgaals-teacher-ui-{{ auth()->id() }}" @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <x-favicon />
        <script>
            (() => {
                let preferences = {};
                try { preferences = JSON.parse(localStorage.getItem('pgaals-comfort')) || {}; } catch {}
                const motion = preferences.motion;
                const theme = ['light', 'dark', 'system'].includes(preferences.theme) ? preferences.theme : 'light';
                let teacherUi = 'current';
                const teacherUiKey = document.documentElement.dataset.teacherUiKey || 'pgaals-teacher-ui';
                try { teacherUi = localStorage.getItem(teacherUiKey) === 'classic' ? 'classic' : 'current'; } catch {}
                const dark = theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.teacherUi = teacherUi;
                document.documentElement.dataset.reducedMotion = String(motion === 'reduce' || matchMedia('(prefers-reduced-motion: reduce)').matches);
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            })();
        </script>
        @if (auth()->user()?->role === 'student')
            <script>
                (() => {
                    const key = 'pgaals-comfort';
                    const update = () => {
                        let preferences = {};
                        try { preferences = JSON.parse(localStorage.getItem(key)) || {}; } catch {}
                        const automatic = !['light', 'dark'].includes(preferences.theme);
                        const hour = new Date().getHours();
                        document.documentElement.classList.toggle('student-night', automatic && (hour >= 19 || hour < 6));
                    };
                    update();
                    window.setInterval(update, 60000);
                    window.addEventListener('pageshow', update);
                    document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
                    window.addEventListener('storage', event => { if (event.key === key) update(); });
                    window.addEventListener('pgaals:preferences', update);
                })();
            </script>
        @endif

        <title>{{ config('app.name', 'AI-PGAALS') }}</title>

        <!-- Fonts -->
        <x-local-fonts />

        @php
            $campusRole = auth()->user()?->role;
            $viteEntries = ['resources/css/app.css', 'resources/js/app.js'];
            if ($campusRole === 'teacher') {
                $viteEntries[] = 'resources/css/teacher-redesign.css';
            }
            $viteEntries[] = 'resources/css/dark-mode.css';
            if ($campusRole === 'student' && ! in_array(request()->route()?->getName(), ['student.assessments.show', 'student.practice.show'], true)) {
                $viteEntries[] = 'resources/css/student-redesign.css';
            }
        @endphp
        <!-- Scripts and workspace styles -->
        @vite($viteEntries)
        @if ($campusRole === 'teacher')
            <script>
                if (document.documentElement.dataset.teacherUi === 'classic') {
                    document.querySelectorAll('link[rel="stylesheet"]').forEach(link => {
                        if (link.href.includes('teacher-redesign')) link.disabled = true;
                    });
                }
            </script>
        @endif
    </head>
    @php
        $hasCampusTheme = $campusRole === 'student';
        $workspaceTheme = in_array($campusRole, ['teacher', 'admin'], true) ? 'staff-theme '.$campusRole.'-theme' : '';
        $routeName = request()->route()?->getName();
        $isAssessmentSession = $routeName === 'student.assessments.show' || $routeName === 'teacher.assessments.take';
    @endphp
    <body class="min-h-screen bg-surface text-on-surface font-body selection:bg-primary-container selection:text-on-primary-container {{ $hasCampusTheme ? 'campus-theme campus-'.$campusRole : $workspaceTheme }} {{ $hasCampusTheme && ! $isAssessmentSession && $routeName !== 'student.practice.show' ? 'student-redesign-active' : '' }}">
        @if ($campusRole === 'student' && ! $isAssessmentSession)
            <audio class="hidden" data-background-music src="{{ asset('audio/student-background-ost.mp3') }}" loop preload="auto" aria-hidden="true"></audio>
        @endif
        @if ($hasCampusTheme && ! $isAssessmentSession && $routeName !== 'student.practice.show')
            <canvas class="student-garden-canvas" aria-hidden="true"></canvas>
        @endif
        {{ $slot }}
        @if ($campusRole === 'student')<x-session-reminder />@endif
        @if (in_array($campusRole, ['teacher', 'student'], true) && ! $isAssessmentSession)
            <x-app-footer />
        @endif
    </body>
</html>
