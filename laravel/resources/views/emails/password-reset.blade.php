<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">MayttSup</x-mail::header>
</x-slot:header>

# Réinitialisation de ton mot de passe

Une demande de réinitialisation a été faite pour ton compte MayttSup.

<x-mail::button :url="$url">Réinitialiser mon mot de passe</x-mail::button>

Ce lien expire dans {{ $expiresInMinutes }} minutes. Tu peux l’utiliser une seule fois.

Tu peux ignorer ce message si tu n’as pas demandé de réinitialisation.

L’équipe MayttSup

<x-slot:footer>
<x-mail::footer>MayttSup</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
