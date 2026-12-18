-- F5/L7: gedeeltelijke levering als echte orderstatus
ALTER TABLE orders MODIFY status enum('CONCEPT','ORDERED','CONFIRMED','SHIPPED','PARTIALLY_DELIVERED','DELIVERED','CANCELLED') DEFAULT 'CONCEPT';
