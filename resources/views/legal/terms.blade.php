@extends('layouts.legal')

@section('title', 'Terms of Service')

@section('content')
<div class="prose prose-slate max-w-none">
    <h1>Terms of Service</h1>
    <p>Last updated: {{ date('F d, Y') }}</p>

    <h2>1. Acceptance of Terms</h2>
    <p>By accessing or using PulseDesk, you agree to be bound by these Terms of Service and all applicable laws and regulations.</p>

    <h2>2. Use of WhatsApp API</h2>
    <p>This service is designed to interface with the Meta WhatsApp Business API. You are responsible for complying with WhatsApp's Business Policy and Commerce Policy.</p>

    <h2>3. Prohibited Activities</h2>
    <p>You agree not to use the service for spamming, harassment, or any illegal activities. Any violation may result in immediate termination of your access.</p>

    <h2>4. Limitation of Liability</h2>
    <p>We provide this service "as is" and are not liable for any damages arising from your use of the Meta WhatsApp API or any service interruptions.</p>
</div>
@endsection
