<?php

namespace VNSPO\DTO;

defined('ABSPATH') || exit;

/**
 * PurgeResult — Data transfer object representing the result of a cache purge operation.
 *
 * @package VNSPO\DTO
 * @since 1.2.1
 */
class PurgeResult
{
    /**
     * @var bool
     */
    private bool $success;

    /**
     * @var string
     */
    private string $message;

    /**
     * @var array
     */
    private array $details;

    /**
     * PurgeResult constructor.
     *
     * @param bool   $success Operation success status.
     * @param string $message Descriptive message.
     * @param array  $details Additional metadata or response details.
     */
    public function __construct(bool $success, string $message = '', array $details = [])
    {
        $this->success = $success;
        $this->message = $message;
        $this->details = $details;
    }

    /**
     * Create successful PurgeResult.
     *
     * @param string $message
     * @param array  $details
     * @return self
     */
    public static function success(string $message = 'Cache purged successfully', array $details = []): self
    {
        return new self(true, $message, $details);
    }

    /**
     * Create failed PurgeResult.
     *
     * @param string $message
     * @param array  $details
     * @return self
     */
    public static function failed(string $message = 'Purge failed', array $details = []): self
    {
        return new self(false, $message, $details);
    }

    /**
     * Check if purge was successful.
     *
     * @return bool
     */
    public function isSuccess(): bool
    {
        return $this->success;
    }

    /**
     * Get response message.
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Get details array.
     *
     * @return array
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Convert to array representation.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'message' => $this->message,
            'details' => $this->details,
        ];
    }
}
