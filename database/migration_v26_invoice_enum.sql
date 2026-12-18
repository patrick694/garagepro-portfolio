-- L1: factuurstatus/type vocabulaire aligneren met code (verstuurd/deels_betaald/offerte)
ALTER TABLE invoices
  MODIFY type enum('factuur','creditnota','offerte') DEFAULT 'factuur',
  MODIFY payment_status enum('concept','open','verstuurd','deels_betaald','betaald','vervallen','geannuleerd') DEFAULT 'concept';
