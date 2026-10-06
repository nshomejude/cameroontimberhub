<x-mail::message layout="security" :subject="__('Confirm your new email address')" :expires="$expires" :preheader="__('Confirm this address to finish changing your email.')" :notYou="__('If you did not request this change, ignore this email and your address will stay as it is. Contact :email if you are concerned.', ['email' => App\Support\Mail\MailLinks::SUPPORT])" :reason="__('You are receiving this email because this address was entered as the new email for a Cameroon Timber Hub account.')">
{{ __('Confirm :email as the new email address for your account using the button below.', ['email' => $newEmail]) }}

<x-mail::button :url="$url">
{{ __('Confirm new email') }}
</x-mail::button>

<x-mail::subcopy>
{{ __('If the button does not work, copy this link into your browser:') }} {{ $url }}
</x-mail::subcopy>
</x-mail::message>
