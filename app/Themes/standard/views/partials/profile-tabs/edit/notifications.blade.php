@include('flute::components.profile-tabs.edit.notifications', [
    'native' => true,
    'user' => $user,
    'channelSettings' => $channelSettings,
    'templateSettings' => $templateSettings,
    'availableChannels' => $availableChannels,
    'groupedTemplates' => $groupedTemplates,
    'locales' => $locales,
    'localeFlags' => $localeFlags,
])
