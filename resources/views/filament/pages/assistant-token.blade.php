<x-filament-panels::page>
    {{-- The panel has no Tailwind build of its own, so this page brings its few styles. --}}
    <style>
        .lc-ai { display: flex; flex-direction: column; gap: 1.5rem; font-size: .875rem; }
        .lc-ai pre { white-space: pre-wrap; word-break: break-all; padding: .75rem; border-radius: .5rem; background: rgb(128 128 128 / .12); font-size: .8rem; }
        .lc-ai table { width: 100%; border-collapse: collapse; }
        .lc-ai th { text-align: left; font-weight: 500; opacity: .6; padding: .5rem 1rem .5rem 0; }
        .lc-ai td { padding: .5rem 1rem .5rem 0; border-top: 1px solid rgb(128 128 128 / .2); }
        .lc-ai .muted { opacity: .6; }
        .lc-ai ul { list-style: disc; padding-left: 1.25rem; }
    </style>

    <div class="lc-ai">
        <x-filament::section heading="What the assistant does">
            <p>Ask questions in your own AI client, such as "did Jos pay his last invoice?" or "which video explains webhooks?". It can also ask to resend an invoice, send a password link or give a few extra days: nothing happens until someone approves the request under Customers &gt; Assistant requests.</p>
            <ul style="margin-top: .5rem;">
                <li>It sees what your role sees: support gets customers and tickets, finance gets invoices and revenue, content gets courses.</li>
                <li>E-mail addresses are masked. Every tool call is written to the audit log.</li>
                <li>The answers pass through your AI client's provider: ask about one customer at a time, not for lists of personal data.</li>
            </ul>
        </x-filament::section>

        @if ($newToken)
            <x-filament::section heading="Your new token" description="Shown once. Copy the command now; after you leave this page the token cannot be shown again.">
                <p>Claude Code:</p>
                <pre>claude mcp add --transport http loopcast {{ $url }} --header "Authorization: Bearer {{ $newToken }}"</pre>
                <p class="muted" style="margin-top: .5rem;">Other MCP clients: server URL <code>{{ $url }}</code>, header <code>Authorization: Bearer &lt;token&gt;</code>.</p>
            </x-filament::section>
        @endif

        <x-filament::section heading="Your tokens">
            @if ($tokens->isEmpty())
                <p class="muted">No token yet.</p>
            @else
                <table>
                    <thead><tr><th>Made</th><th>Last used</th><th>Ends</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($tokens as $token)
                            <tr>
                                <td>{{ $token->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $token->last_used_at?->format('d/m/Y H:i') ?? 'never' }}</td>
                                <td>{{ $token->expires_at?->format('d/m/Y') ?? '—' }}</td>
                                <td style="text-align: right;">
                                    <x-filament::button color="danger" size="sm" wire:click="revoke({{ $token->id }})" wire:confirm="Revoke this token? The AI client that uses it stops working.">
                                        Revoke
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
