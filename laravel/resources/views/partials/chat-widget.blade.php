<div class="chat-widget" data-chat-widget
    data-chat-base="{{ url('/tchat') }}"
    data-chat-authenticated="{{ auth()->check() ? 'true' : 'false' }}"
    data-chat-staff="{{ auth()->user()?->isChatStaff() ? 'true' : 'false' }}"
    data-chat-admin="{{ auth()->user()?->is_admin ? 'true' : 'false' }}">
    <button class="chat-toggle" type="button" aria-label="Ouvrir le tchat MayttSup" aria-controls="mayytsup-chat" aria-expanded="false" data-chat-toggle>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M20.5 11.4a8.5 8.5 0 0 1-8.6 8.4 8.8 8.8 0 0 1-3.3-.6L4 21l1.4-4.4a8.3 8.3 0 0 1-2-5.2 8.6 8.6 0 0 1 17.1 0Z"/>
            <path d="M8 11.5h.1m3.9 0h.1m3.9 0h.1" stroke-width="2.6"/>
        </svg>
    </button>

    <section id="mayytsup-chat" class="chat-panel" aria-labelledby="mayytsup-chat-title" data-chat-panel hidden>
        <header class="chat-header">
            @auth
                <button type="button" class="chat-icon-button" aria-label="Revenir aux conversations" data-chat-back hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H5m6-6-6 6 6 6"/></svg>
                </button>
            @endauth
            <div class="chat-heading">
                <h2 id="mayytsup-chat-title">Tchat MayttSup</h2>
                <p data-chat-subtitle>{{ auth()->user()?->isChatStaff() ? 'Conversations d’assistance' : 'Avec l’équipe MayttSup' }}</p>
            </div>
            @auth
                <button type="button" class="chat-icon-button" aria-label="Actions de modération" aria-controls="chat-moderation" aria-expanded="false" data-chat-moderate hidden>
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                </button>
            @endauth
            <button type="button" class="chat-icon-button" aria-label="Fermer le tchat" data-chat-close>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>

        @auth
            <div class="chat-channels" role="group" aria-label="Types de conversation">
                <button type="button" data-chat-channel="support" aria-pressed="true">Assistance</button>
                <button type="button" data-chat-channel="direct" aria-pressed="false">
                    Messages privés
                    <span class="chat-direct-indicator" data-chat-direct-indicator hidden>
                        <span class="chat-visually-hidden"> (conversation ouverte)</span>
                    </span>
                </button>
            </div>

            <div class="chat-conversations" data-chat-conversations hidden>
                <p class="chat-empty" data-chat-inbox-empty hidden>Aucune conversation pour l’instant.</p>
                @if (auth()->user()->is_admin)
                    <a class="chat-members-link" href="{{ route('admin.members.index') }}" data-chat-members-link hidden>Ouvrir une fiche membre</a>
                @endif
                <ul class="chat-threads" aria-label="Conversations avec les membres" data-chat-threads></ul>
                <button type="button" class="chat-load" data-chat-more-threads hidden>Afficher plus de conversations</button>
            </div>

            <div class="chat-history" data-chat-history hidden>
                <button type="button" class="chat-load" data-chat-more-messages hidden>Afficher les messages précédents</button>
                <p class="chat-empty" data-chat-thread-empty hidden>Aucun message pour l’instant.</p>
                <div class="chat-log" role="log" aria-label="Messages de la conversation" data-chat-log></div>
            </div>

            <div class="chat-feedback" data-chat-feedback hidden>
                <p data-chat-notice role="status"></p>
                <a href="{{ route('login') }}" data-chat-reconnect hidden>Se reconnecter</a>
                <a href="{{ route('pricing') }}" data-chat-prices hidden>Voir les tarifs</a>
            </div>

            <form class="chat-composer" data-chat-composer hidden>
                <label class="chat-visually-hidden" for="mayytsup-chat-message">Écrire un message</label>
                <textarea id="mayytsup-chat-message" name="body" rows="2" maxlength="3000" placeholder="Écrire un message…" data-chat-input required></textarea>
                <button type="submit" class="chat-send" aria-label="Envoyer le message" title="Envoyer le message" data-chat-send disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 3-7 18-3.6-7.4L3 10l18-7ZM21 3 10.4 13.6"/></svg>
                </button>
            </form>

            <div id="chat-moderation" class="chat-moderation" role="group" aria-labelledby="chat-moderation-title" data-chat-menu hidden>
                <p id="chat-moderation-title" data-chat-menu-title></p>
                <div data-chat-menu-actions></div>
            </div>
        @else
            <div class="chat-guest">
                <p>Connecte-toi pour échanger en privé avec l’équipe MayttSup.</p>
                <a class="chat-login" href="{{ route('login') }}">Se connecter</a>
            </div>
        @endauth
    </section>
</div>
