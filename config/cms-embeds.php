<?php

// Patterns are shared with the browser. Only captured identifiers are used to build iframe URLs.
// Accept only known sharing parameters; never copy them into iframe URLs.
$tracking = 'utm_(?:source|medium|campaign|content|term|id)=[A-Za-z0-9._%+\~-]{0,200}';
$youtubeQuery = '(?:si=[A-Za-z0-9_-]{1,200}|feature=[A-Za-z0-9_-]{1,80}|'.$tracking.'|(?:t|start)=[0-9]{1,9}s?)';
$vimeoQuery = '(?:share=[A-Za-z0-9_-]{1,80}|'.$tracking.')';
$spotifyQuery = '(?:si=[A-Za-z0-9_-]{1,200}|'.$tracking.')';
$soundcloudQuery = '(?:si=[A-Za-z0-9_-]{1,200}|'.$tracking.')';
// The separator is fixed according to whether the base URL already has a query.
$suffix = static fn (string $query, string $separator = '\\?'): string => '(?:'.$separator.$query.'(?:&'.$query.')*)?';
return [
    'youtube' => ['label'=>'YouTube','enabled'=>env('CMS_EMBED_YOUTUBE',true),'pattern'=>'https://(?:(?:www\.|m\.)?youtube\.com/(?:watch\?v=([A-Za-z0-9_-]{11})'.$suffix($youtubeQuery,'&').'|(?:embed/|shorts/)([A-Za-z0-9_-]{11})'.$suffix($youtubeQuery).')|youtu\.be/([A-Za-z0-9_-]{11})'.$suffix($youtubeQuery).')','prefix'=>'https://www.youtube-nocookie.com/embed/','example'=>'https://www.youtube.com/watch?v=abcdefghijk'],
    'vimeo' => ['label'=>'Vimeo','enabled'=>env('CMS_EMBED_VIMEO',true),'pattern'=>'https://(?:(?:www\.)?vimeo\.com/|player\.vimeo\.com/video/)([0-9]{1,20})'.$suffix($vimeoQuery),'prefix'=>'https://player.vimeo.com/video/','example'=>'https://vimeo.com/123456789'],
    'calendar' => ['label'=>'Google Calendar','enabled'=>env('CMS_EMBED_CALENDAR',true),'pattern'=>'https://calendar\.google\.com/calendar/embed\?src=((?:[A-Za-z0-9._+@-]|%40|%23|%2B){1,500})','prefix'=>'https://calendar.google.com/calendar/embed?src=','example'=>'https://calendar.google.com/calendar/embed?src=public%40gmail.com'],
    'spotify' => ['label'=>'Spotify','enabled'=>env('CMS_EMBED_SPOTIFY',true),'pattern'=>'https://open\.spotify\.com/(?:embed/)?((?:track|album|playlist|episode|show)/[A-Za-z0-9]{22})'.$suffix($spotifyQuery),'prefix'=>'https://open.spotify.com/embed/','example'=>'https://open.spotify.com/track/0123456789ABCDEFGHIJKL'],
    'soundcloud' => ['label'=>'SoundCloud','enabled'=>env('CMS_EMBED_SOUNDCLOUD',true),'pattern'=>'https://(?:www\.)?soundcloud\.com/([A-Za-z0-9_-]+/[A-Za-z0-9_-]+)'.$suffix($soundcloudQuery),'prefix'=>'https://w.soundcloud.com/player/?url=','example'=>'https://soundcloud.com/artist/track'],
];
