<?php

test('public booking is rate limited to prevent automated reservation abuse', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post(route('public-booking.store'), [])
            ->assertSessionHasErrors(['business_id', 'customer_name', 'customer_phone', 'user_id', 'start_time']);
    }

    $this->post(route('public-booking.store'), [])->assertTooManyRequests();
});
