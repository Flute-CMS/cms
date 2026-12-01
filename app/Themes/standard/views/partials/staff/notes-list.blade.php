{{-- $list = notes of one subject, newest first. --}}
<ul class="staff-notes__list">
    @foreach ($list as $note)
        @php($by = $people[$note['author']] ?? ['name' => __('staff.notes.gone_author'), 'src' => null])
        <li class="staff-note">
            <x-avatar size="sm" :src="$by['src']" alt="" :fallback="mb_strtoupper(mb_substr($by['name'], 0, 1))" />
            <div class="staff-note__body">
                <div class="staff-note__head">
                    <span class="staff-note__author">{{ $by['name'] }}</span>
                    <time class="staff__meta" datetime="{{ $note['at']->format(DATE_ATOM) }}" title="{{ $note['at']->format('d.m.Y H:i') }}">{{ carbon($note['at'])->diffForHumans() }}</time>
                    @if (\Flute\Core\Moderation\StaffNotes::deletable($note['author'], $actor))
                        {{-- Hover-only on pointer devices; touch gets it in a menu. --}}
                        @php($delete = 'data-staff-note-delete="' . e(__('staff.notes.delete_confirm')) . '" hx-post="' . e(url('staff/notes/delete')) . '" hx-vals="' . e(json_encode(['id' => $note['id']] + $carry)) . '" hx-target="#staff-notes" hx-swap="outerHTML" hx-trigger="confirmed" hx-disinherit="*"')
                        <button type="button" class="staff__quiet staff-note__delete staff-note__delete--danger" {!! $delete !!}>@t('staff.notes.delete')</button>
                        <span class="staff-note__more">
                            <x-dropdown :id="'staff-note-menu-' . $note['id']" label="⋯" placement="bottom-end" class="button--ghost button--sm" aria-label="{{ __('staff.notes.menu') }}">
                                <button type="button" class="menu-item menu-item--danger" role="menuitem" {!! $delete !!}>@t('staff.notes.delete')</button>
                            </x-dropdown>
                        </span>
                    @endif
                </div>
                <p class="staff-note__text">{{ $note['text'] }}</p>
            </div>
        </li>
    @endforeach
</ul>
