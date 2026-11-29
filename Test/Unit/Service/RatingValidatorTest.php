<?php
declare(strict_types=1);

namespace Yireo\HyvaWithoutGraphQl\Test\Unit\Service;

use ArrayIterator;
use Magento\Framework\DataObject;
use Magento\Review\Model\Rating;
use Magento\Review\Model\ResourceModel\Rating\Collection as RatingCollection;
use Magento\Review\Model\ResourceModel\Rating\CollectionFactory as RatingCollectionFactory;
use Magento\Review\Model\Review;
use PHPUnit\Framework\TestCase;
use Yireo\HyvaWithoutGraphQl\Exception\ReviewInputException;
use Yireo\HyvaWithoutGraphQl\Service\RatingValidator;

class RatingValidatorTest extends TestCase
{
    public function testNoActiveRatingsAcceptsNoVotes(): void
    {
        $this->assertSame([], $this->createValidator([])->validate([], 1));
    }

    public function testValidVotesAreReturned(): void
    {
        $validator = $this->createValidator([1 => [1, 2, 3], 2 => [6, 7]]);

        $this->assertSame([1 => 2, 2 => 7], $validator->validate([1 => 2, 2 => 7], 1));
    }

    public function testOptionOfOtherRatingIsRejected(): void
    {
        $this->expectException(ReviewInputException::class);
        $this->expectExceptionMessage('The selected rating is not valid.');

        $this->createValidator([1 => [1, 2], 2 => [6, 7]])->validate([1 => 6, 2 => 7], 1);
    }

    public function testInactiveRatingIsRejected(): void
    {
        $this->expectException(ReviewInputException::class);
        $this->expectExceptionMessage('The selected rating is not valid.');

        $this->createValidator([1 => [1, 2]])->validate([1 => 1, 9 => 1], 1);
    }

    public function testMissingRatingIsRejected(): void
    {
        $this->expectException(ReviewInputException::class);
        $this->expectExceptionMessage('Please select one of each of the ratings above.');

        $this->createValidator([1 => [1, 2], 2 => [6, 7]])->validate([1 => 1], 1);
    }

    public function testCollectionIsFilteredOnProductEntityActiveAndStore(): void
    {
        $collection = $this->createCollection([]);
        $collection->expects($this->once())->method('addEntityFilter')->with(Review::ENTITY_PRODUCT_CODE);
        $collection->expects($this->once())->method('setActiveFilter')->with(true);
        $collection->expects($this->once())->method('setStoreFilter')->with(4);
        $collection->expects($this->once())->method('addOptionToItems');

        $this->createValidatorForCollection($collection)->validate([], 4);
    }

    /**
     * @param array<int, int[]> $ratings
     * @return RatingValidator
     */
    private function createValidator(array $ratings): RatingValidator
    {
        return $this->createValidatorForCollection($this->createCollection($ratings));
    }

    private function createValidatorForCollection(RatingCollection $collection): RatingValidator
    {
        $collectionFactory = $this->createMock(RatingCollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        return new RatingValidator($collectionFactory);
    }

    /**
     * @param array<int, int[]> $ratings
     * @return RatingCollection&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createCollection(array $ratings): RatingCollection
    {
        $items = [];
        foreach ($ratings as $ratingId => $optionIds) {
            $rating = $this->getMockBuilder(Rating::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getId'])
                ->getMock();
            $rating->method('getId')->willReturn($ratingId);
            $rating->setData('options', array_map(
                static fn (int $optionId): DataObject => new DataObject(['id' => $optionId]),
                $optionIds
            ));
            $items[] = $rating;
        }

        $collection = $this->createMock(RatingCollection::class);
        $collection->method('addEntityFilter')->willReturnSelf();
        $collection->method('setActiveFilter')->willReturnSelf();
        $collection->method('setStoreFilter')->willReturnSelf();
        $collection->method('addOptionToItems')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new ArrayIterator($items));

        return $collection;
    }
}
