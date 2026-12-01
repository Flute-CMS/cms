@php
    /** @var array<string,mixed> $data */
    $emails = $data['emails'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $available = (bool) ($data['available'] ?? false);
@endphp
<h2>Mailer</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $count }}</span>
            <span class="label">Emails sent</span>
        </div>
    </div>
</div>

@if($count > 0)
    <h3>Sent messages</h3>
    <table>
        <thead>
            <tr><th style="width:44px;">#</th><th style="width:240px;">To</th><th>Subject</th><th style="width:240px;">From</th></tr>
        </thead>
        <tbody>
        @foreach($emails as $i => $email)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><span class="font-normal">{{ $email['to'] ?? '' }}</span></td>
                <td>{{ $email['subject'] ?? '' }}</td>
                <td><span class="font-normal">{{ $email['from'] ?? '' }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@elseif($available)
    <div class="empty empty-panel">
        <p>No emails were sent.</p>
    </div>
@else
    <div class="empty empty-panel">
        <p>No emails were sent.</p>
        <p class="text-muted">Per-request send capture is not wired into the mail service, so a sent message list cannot be shown here.</p>
    </div>
@endif
