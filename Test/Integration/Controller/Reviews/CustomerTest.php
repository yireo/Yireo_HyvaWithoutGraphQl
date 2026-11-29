<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Integration\Controller\Reviews;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * @magentoAppArea frontend
 */
class CustomerTest extends AbstractController
{
    public function testGuestIsRejected(): void
    {
        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(401, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertFalse($data['success']);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     */
    public function testSignedInCustomerWithoutReviewsGetsEmptyList(): void
    {
        Bootstrap::getObjectManager()->get(CustomerSession::class)->setCustomerId(1);

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertSame([], $data['items']);
        $this->assertSame(5, $data['page_info']['page_size']);
        $this->assertSame(1, $data['page_info']['current_page']);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     */
    public function testPageSizeIsCapped(): void
    {
        Bootstrap::getObjectManager()->get(CustomerSession::class)->setCustomerId(1);

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setParams(['page_size' => '9999']);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $data = json_decode($response->getBody(), true);
        $this->assertSame(50, $data['page_info']['page_size']);
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoDataFixture Magento/Review/_files/customer_review_with_rating.php
     */
    public function testReviewsAreReturnedInGraphQlShape(): void
    {
        Bootstrap::getObjectManager()->get(CustomerSession::class)->setCustomerId(1);

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());

        $data = json_decode($response->getBody(), true);
        $this->assertCount(1, $data['items']);
        $this->assertSame(1, $data['page_info']['total_pages']);

        $review = $data['items'][0];
        $this->assertSame('Review Summary', $review['summary']);
        $this->assertSame('Review text', $review['text']);
        $this->assertSame('Nickname', $review['nickname']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $review['created_at']);
        $this->assertSame('simple', $review['product']['sku']);
        $this->assertSame('Simple Product', $review['product']['name']);
        $this->assertArrayHasKey('url', $review['product']['image']);
        $this->assertArrayHasKey('label', $review['product']['image']);

        $this->assertCount(2, $review['ratings_breakdown']);
        foreach ($review['ratings_breakdown'] as $rating) {
            $this->assertNotSame('', $rating['name']);
            $this->assertIsInt($rating['value']);
            $this->assertGreaterThan(0, $rating['value']);
        }
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoDataFixture Magento/Review/_files/customer_review_with_rating.php
     */
    public function testReviewsOfOtherCustomersAreNotReturned(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $otherCustomer = $objectManager->create(CustomerInterfaceFactory::class)->create();
        $otherCustomer->setWebsiteId(1);
        $otherCustomer->setEmail('other-reviewer@example.com');
        $otherCustomer->setFirstname('Other');
        $otherCustomer->setLastname('Reviewer');
        $otherCustomer = $objectManager->get(CustomerRepositoryInterface::class)->save($otherCustomer);

        $objectManager->get(CustomerSession::class)->setCustomerId((int)$otherCustomer->getId());

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $this->assertSame([], json_decode($response->getBody(), true)['items']);
    }

    /**
     * @magentoConfigFixture default_store yireo_hyva_without_graph_ql/settings/enabled 0
     * @magentoDataFixture Magento/Customer/_files/customer.php
     */
    public function testDisabledModuleReturnsNotFound(): void
    {
        Bootstrap::getObjectManager()->get(CustomerSession::class)->setCustomerId(1);

        /** @var HttpRequest $request */
        $request = $this->getRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch('hyva-without-graphql/reviews/customer');

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(404, $response->getHttpResponseCode());
    }

    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->get(CustomerSession::class)->setCustomerId(null);
        parent::tearDown();
    }
}
