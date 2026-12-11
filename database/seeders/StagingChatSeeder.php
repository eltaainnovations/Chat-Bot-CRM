<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;

class StagingChatSeeder extends Seeder
{
    public function run(): void
    {
        $agent = User::first();

        if (!$agent) {
            $this->command->error('No users found. Create a user first: php artisan tinker');
            return;
        }

        $testContacts = [
            [
                'phone' => '919876543210',
                'name'  => 'Rahul Sharma',
                'thread' => [
                    [null,       'text', 'Hello! I need help with my order.'],
                    [$agent->id, 'text', "Hi Rahul! Sure, I can help. What's your order number?"],
                    [null,       'text', "It's #12345. I haven't received it yet."],
                    [$agent->id, 'text', 'Let me check that for you right away!'],
                    [null,       'text', 'Please hurry, it was supposed to arrive yesterday.'],
                ],
            ],
            [
                'phone' => '917012345678',
                'name'  => 'Priya Patel',
                'thread' => [
                    [null,       'text', 'Hi, I want to return a product.'],
                    [$agent->id, 'text', 'Of course! What product would you like to return?'],
                    [null,       'image', '[Image]'],
                    [null,       'text',  'This is the item — it arrived damaged.'],
                    [$agent->id, 'text', "I'm sorry to hear that. I'll initiate a replacement for you."],
                ],
            ],
            [
                'phone' => '918900001111',
                'name'  => 'Amit Kumar',
                'thread' => [
                    [null,       'text', 'Is your store open on Sundays?'],
                    [$agent->id, 'text', 'Yes! We are open 10am–8pm every day including Sundays.'],
                    [null,       'text', 'Great, thank you!'],
                ],
            ],
            [
                'phone' => '916600223344',
                'name'  => 'Sneha Reddy',
                'thread' => [
                    [null, 'text', 'I have a billing question.'],
                ],
            ],
        ];

        foreach ($testContacts as $data) {
            $contact = Contact::updateOrCreate(
                ['phone' => $data['phone']],
                ['name'  => $data['name']]
            );

            $conversation = Conversation::firstOrCreate(
                ['contact_id' => $contact->id, 'status' => 'Open'],
                ['claimed_by' => null, 'unread_count' => 0]
            );

            // Add messages with slightly staggered timestamps
            $time = now()->subMinutes(count($data['thread']) * 3);
            foreach ($data['thread'] as $idx => [$senderId, $type, $body]) {
                // sender_id is nullable in the DB (null = inbound from customer)
                // but Laravel's create() won't pass null for a non-fillable key.
                // Use DB::table() to bypass the Eloquent null-guard.
                \Illuminate\Support\Facades\DB::table('messages')->insert([
                    'conversation_id' => $conversation->id,
                    'sender_id'       => $senderId,   // null = customer inbound
                    'body'            => $body,
                    'type'            => $type,
                    'is_internal'     => 0,
                    'created_at'      => $time->copy()->addMinutes($idx * 3),
                    'updated_at'      => $time->copy()->addMinutes($idx * 3),
                ]);
            }

            // Set unread count = number of inbound messages without a subsequent agent reply
            // $lastInbound = collect($data['thread'])->last(fn($m) => $m[0] === null);
            // $hasAgentAfter = collect($data['thread'])
            //     ->after(fn($m) => $m === $lastInbound)
            //     ->first(fn($m) => $m[0] !== null);
        
        	$thread = collect($data['thread']);

			$lastInboundIndex = $thread->keys()
    			->last(fn($i) => $thread[$i][0] === null);

			$hasAgentAfter = false;

			if ($lastInboundIndex !== null) {
    			$hasAgentAfter = $thread
        		->slice($lastInboundIndex + 1)
        		->contains(fn($m) => $m[0] !== null);
			}

            $unread = (!$hasAgentAfter && $lastInboundIndex !== null) ? 1 : 0;
            $conversation->update(['unread_count' => $unread]);
            $conversation->touch();
        }

        $this->command->info('✅ Staging chat data seeded — ' . count($testContacts) . ' conversations created.');
        $this->command->info('   Login at /login → go to /dashboard to see the chat UI.');
    }
}