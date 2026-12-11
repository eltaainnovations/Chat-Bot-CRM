@extends('layouts.legal')

@section('title', 'Privacy Policy')

@section('content')
<div>
    <h1>Privacy Policy</h1>
    <p class="text-sm text-slate-500 italic">Last updated: {{ date('F d, Y') }}</p>

    <p>This Privacy Policy describes our policies and procedures on the collection, use, and disclosure of your information when you use PulseDesk.</p>

    <h2>1. Information We Collect</h2>
    <p>We only collect information necessary to provide the CRM service, including:</p>
    <ul>
        <li>Phone numbers for messaging via the WhatsApp Business API.</li>
        <li>Message content and metadata for communication history.</li>
        <li>Names or aliases you assign to contacts.</li>
    </ul>

    <h2>2. How We Use Your Information</h2>
    <p>We use your data to facilitate communication between your business and your customers via WhatsApp. We do not sell your data to third parties.</p>

    <h2>3. Meta WhatsApp API</h2>
    <p>This application uses the Meta WhatsApp Business API. By using this service, you also agree to Meta's privacy policies regarding the WhatsApp Business Platform.</p>

    <h2>4. Data Security</h2>
    <p>We implement industry-standard security measures to protect your information from unauthorized access.</p>
</div>
@endsection
