import {test, LUMA_THEME} from './lib/salesblock-geo';
import {defineSalesBlockGeoTests} from './lib/salesblock-geo-tests';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

test.describe('SalesBlock by geo location (Luma)', function () {
    defineSalesBlockGeoTests(LUMA_THEME);
});
