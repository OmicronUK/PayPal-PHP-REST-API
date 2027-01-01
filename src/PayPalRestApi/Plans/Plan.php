<?php

namespace PayPalRestApi\Plans;

use PayPalRestApi\Core\PayPalClient;
use PayPalRestApi\Plans\Response\PlanResponse;

class Plan
{
    /** the most PayPal gives at once; without page_size it gives 10 */
    private const PAGE_SIZE = 20;

    private PayPalClient $client;

    public function __construct(PayPalClient $client)
    {
        $this->client = $client;
    }

    public function create(
        string $productId,
        string $name,
        string $description,
        BillingCycle $billingCycle
    ): PlanResponse {
        $response =  $this->client->request('POST', '/v1/billing/plans', [
            'product_id' => $productId,
            'name' => $name,
            'description' => $description,
            'billing_cycles' => [
                $billingCycle->toArray()
            ],
            'payment_preferences' => [
                'auto_bill_outstanding' => true,
                'setup_fee' => [
                    'value' => $billingCycle->getSetupFee(),
                    'currency_code' => strtoupper($billingCycle->getCurrency())
                ],
                'setup_fee_failure_action' => 'CONTINUE',
                'payment_failure_threshold' => $billingCycle->getFailureThreshold()
            ]
        ]);

        return PlanResponse::fromApiResponse($response);
    }

    public function get(string $planId): PlanResponse
    {
        $response = $this->client->request('GET', "/v1/billing/plans/{$planId}");

        return PlanResponse::fromApiResponse($response);
    }
  
    /**
     * All plans, from every page of the list.
     *
     * @param string|null $status null for plans of any status
     * @return PlanResponse[]
     */
    public function list(?string $status = 'ACTIVE'): array
    {
        $plans = [];
        $page = 0;

        // detailed output
        $this->client->preferRepresentation();

        try {
            do {
                $query = ['page_size' => self::PAGE_SIZE, 'page' => ++$page, 'total_required' => 'true'];
                if ($status !== null) {
                    $query['status'] = $status;
                }

                $response = $this->client->request('GET', '/v1/billing/plans?' . http_build_query($query));
                $pagePlans = $response['plans'] ?? [];

                foreach ($pagePlans as $planData) {
                    // the status filter is not in the PayPal reference, so it is applied here too
                    if ($status === null || ($planData['status'] ?? $status) === $status) {
                        $plans[] = PlanResponse::fromApiResponse($planData);
                    }
                }

                $hasMore = isset($response['total_pages'])
                    ? $page < $response['total_pages']
                    : count($pagePlans) === self::PAGE_SIZE;
            } while ($hasMore);
        } finally {
            // reset the shared client flag
            $this->client->preferRepresentation(false);
        }

        return $plans;
    }

    public function patch(string $planId, array $operations): void
    {
        $this->client->request('PATCH', "/v1/billing/plans/{$planId}", $operations);
    }

    public function updatePricing(string $planId, int $sequence, float $amount, string $currency): void
    {
        $this->client->request('POST', "/v1/billing/plans/{$planId}/update-pricing-schemes", [
            'pricing_schemes' => [[
                'billing_cycle_sequence' => $sequence,
                'pricing_scheme' => [
                    'fixed_price' => [
                        'value' => number_format($amount, 2, '.', ''),
                        'currency_code' => strtoupper($currency),
                    ],
                ],
            ]],
        ]);
    }

    public function activate(string $planId): array
    {
        return $this->client->request('POST', "/v1/billing/plans/{$planId}/activate");
    }

    public function deactivate(string $planId): array
    {
        return $this->client->request('POST', "/v1/billing/plans/{$planId}/deactivate");
    }
}
