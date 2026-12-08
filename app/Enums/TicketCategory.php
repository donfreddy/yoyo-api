<?php

namespace App\Enums;

/** Support ticket category. Fare disputes and safety reports are tickets with a ride attached. */
enum TicketCategory: string
{
    use HasEnumHelpers;

    case General = 'general';
    case RideIssue = 'ride_issue';
    case FareDispute = 'fare_dispute';
    case Payment = 'payment';
    case Safety = 'safety';
    case DriverBehavior = 'driver_behavior';
    case LostItem = 'lost_item';
    case Account = 'account';
    case Other = 'other';

    /** Safety reports jump the queue; money and ride problems come next. */
    public function defaultPriority(): TicketPriority
    {
        return match ($this) {
            self::Safety => TicketPriority::Urgent,
            self::DriverBehavior, self::FareDispute, self::Payment => TicketPriority::High,
            self::RideIssue, self::LostItem => TicketPriority::Medium,
            default => TicketPriority::Low,
        };
    }
}
