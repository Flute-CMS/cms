{{-- The panel region. Drawn inside the page, and alone as the answer to a move between records. --}}
<section class="staff__detail" id="{{ \Flute\Core\Moderation\Controllers\StaffController::PANEL }}" data-staff-region="detail">
    <div class="staff__panel">
        @include('flute::partials.staff.detail')
    </div>
</section>
