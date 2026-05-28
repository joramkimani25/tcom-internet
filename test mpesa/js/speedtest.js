// js/speedtest.js - Real Internet Speed Test Implementation
class SpeedTest {
    constructor() {
        this.results = {
            download: 0,
            upload: 0,
            ping: 0,
            jitter: 0
        };
        this.isRunning = false;
        this.onProgress = null;
        this.onComplete = null;
        
        // Calibration factor - can be adjusted based on network conditions
        this.calibrationFactor = 1.2; // Multiply results by this to account for overhead
    }

    async start(progressCallback, completeCallback) {
        if (this.isRunning) return;
        
        this.isRunning = true;
        this.onProgress = progressCallback;
        this.onComplete = completeCallback;
        
        try {
            // Step 1: Ping Test
            this.onProgress?.('ping', 0, 'Testing connection...');
            await this.testPing();
            
            // Step 2: Download Test
            this.onProgress?.('download', 33, 'Testing download speed...');
            await this.testDownload();
            
            // Step 3: Upload Test
            this.onProgress?.('upload', 66, 'Testing upload speed...');
            await this.testUpload();
            
            // Step 4: Save Results
            this.onProgress?.('complete', 100, 'Saving results...');
            await this.saveResults();
            
            this.onComplete?.(this.results);
            
        } catch (error) {
            console.error('Speed test error:', error);
            this.onComplete?.(null, error.message);
        } finally {
            this.isRunning = false;
        }
    }

    async testPing() {
        const pingResults = [];
        const testCount = 5;
        
        for (let i = 0; i < testCount; i++) {
            const startTime = performance.now();
            
            try {
                const response = await fetch(`api/speedtest.php?action=ping&t=${Date.now()}`, {
                    method: 'GET',
                    cache: 'no-cache'
                });
                
                if (!response.ok) throw new Error('Ping request failed');
                
                const endTime = performance.now();
                const pingTime = endTime - startTime;
                pingResults.push(pingTime);
                
                // Update progress
                this.onProgress?.('ping', (i + 1) / testCount * 33, 
                    `Testing connection... ${i + 1}/${testCount}`);
                
                // Wait 100ms between pings
                await new Promise(resolve => setTimeout(resolve, 100));
                
            } catch (error) {
                console.warn(`Ping test ${i + 1} failed:`, error);
            }
        }
        
        if (pingResults.length > 0) {
            // Calculate average ping and jitter
            const avgPing = pingResults.reduce((a, b) => a + b, 0) / pingResults.length;
            const jitter = this.calculateJitter(pingResults);
            
            this.results.ping = Math.round(avgPing);
            this.results.jitter = Math.round(jitter * 100) / 100;
        }
    }

    async testDownload() {
        const testSizes = [2, 5, 10]; // MB - larger sizes for better accuracy
        const speeds = [];
        let bestSpeed = 0;
        
        for (let i = 0; i < testSizes.length; i++) {
            const size = testSizes[i];
            
            try {
                // Multiple attempts for each size to get best measurement
                for (let attempt = 0; attempt < 2; attempt++) {
                    const startTime = performance.now();
                    let bytesReceived = 0;
                    let firstByteTime = null;
                    
                    const response = await fetch(`api/speedtest.php?action=download&size=${size}&t=${Date.now()}&attempt=${attempt}`, {
                        method: 'GET',
                        cache: 'no-cache',
                        headers: {
                            'Cache-Control': 'no-cache, no-store, must-revalidate',
                            'Pragma': 'no-cache'
                        }
                    });
                    
                    if (!response.ok) throw new Error('Download test failed');
                    
                    const reader = response.body.getReader();
                    
                    while (true) {
                        const { done, value } = await reader.read();
                        if (done) break;
                        
                        if (!firstByteTime) {
                            firstByteTime = performance.now();
                        }
                        
                        bytesReceived += value.length;
                        
                        // Update progress with current speed
                        const currentTime = performance.now();
                        const duration = (currentTime - firstByteTime) / 1000;
                        
                        if (duration > 0.1) { // Only calculate after 100ms to avoid startup jitter
                            const currentSpeed = (bytesReceived * 8) / (duration * 1000000); // Convert to Mbps
                            bestSpeed = Math.max(bestSpeed, currentSpeed);
                            
                            this.onProgress?.('download', 33 + ((i * 2 + attempt) / (testSizes.length * 2)) * 33, 
                                `Download: ${currentSpeed.toFixed(1)} Mbps`);
                        }
                    }
                    
                    const endTime = performance.now();
                    const totalDuration = (endTime - firstByteTime) / 1000;
                    
                    if (totalDuration > 0.2 && bytesReceived > 100000) { // Valid measurement
                        const speedMbps = (bytesReceived * 8) / (totalDuration * 1000000);
                        speeds.push(speedMbps);
                        bestSpeed = Math.max(bestSpeed, speedMbps);
                    }
                }
                
            } catch (error) {
                console.warn(`Download test for ${size}MB failed:`, error);
            }
        }
        
        if (speeds.length > 0) {
            // Apply calibration factor to account for network overhead
            const calibratedSpeed = bestSpeed * this.calibrationFactor;
            this.results.download = Math.round(calibratedSpeed * 100) / 100;
        }
    }

    async testUpload() {
        const testSizes = [1, 2, 4]; // MB - better sizes for upload testing
        const speeds = [];
        let bestSpeed = 0;
        
        for (let i = 0; i < testSizes.length; i++) {
            const size = testSizes[i];
            
            try {
                // Generate consistent test data (faster than random)
                const chunkSize = 1024; // 1KB chunks
                const totalChunks = (size * 1024 * 1024) / chunkSize;
                const testChunk = new Uint8Array(chunkSize).fill(65); // Fill with 'A'
                
                // Build complete data
                const testData = new Uint8Array(size * 1024 * 1024);
                for (let j = 0; j < totalChunks; j++) {
                    testData.set(testChunk, j * chunkSize);
                }
                
                // Multiple attempts for better accuracy
                for (let attempt = 0; attempt < 2; attempt++) {
                    const startTime = performance.now();
                    
                    const response = await fetch(`api/speedtest.php?action=upload&size=${size}&t=${Date.now()}&attempt=${attempt}`, {
                        method: 'POST',
                        body: testData,
                        cache: 'no-cache',
                        headers: {
                            'Content-Type': 'application/octet-stream',
                            'Cache-Control': 'no-cache'
                        }
                    });
                    
                    if (!response.ok) throw new Error('Upload test failed');
                    
                    const endTime = performance.now();
                    const duration = (endTime - startTime) / 1000;
                    
                    if (duration > 0.2) { // Valid measurement threshold
                        const speedMbps = (testData.length * 8) / (duration * 1000000);
                        speeds.push(speedMbps);
                        bestSpeed = Math.max(bestSpeed, speedMbps);
                        
                        this.onProgress?.('upload', 66 + ((i * 2 + attempt) / (testSizes.length * 2)) * 33, 
                            `Upload: ${speedMbps.toFixed(1)} Mbps`);
                    }
                }
                
            } catch (error) {
                console.warn(`Upload test for ${size}MB failed:`, error);
            }
        }
        
        if (speeds.length > 0) {
            // Apply calibration factor to account for network overhead
            const calibratedSpeed = bestSpeed * this.calibrationFactor;
            this.results.upload = Math.round(calibratedSpeed * 100) / 100;
        }
    }

    async saveResults() {
        try {
            const response = await fetch('api/speedtest.php?action=save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    download_mbps: this.results.download,
                    upload_mbps: this.results.upload,
                    ping_ms: this.results.ping,
                    jitter_ms: this.results.jitter
                })
            });
            
            if (!response.ok) {
                throw new Error('Failed to save results');
            }
            
            const result = await response.json();
            console.log('Speed test results saved:', result);
            
        } catch (error) {
            console.warn('Failed to save speed test results:', error);
        }
    }

    calculateJitter(pingResults) {
        if (pingResults.length < 2) return 0;
        
        let jitterSum = 0;
        for (let i = 1; i < pingResults.length; i++) {
            jitterSum += Math.abs(pingResults[i] - pingResults[i-1]);
        }
        
        return jitterSum / (pingResults.length - 1);
    }

    getQualityRating() {
        const { download, ping } = this.results;
        
        console.log(`Quality rating check: Download: ${download} Mbps, Ping: ${ping} ms`);
        
        // Very generous thresholds for positive user experience
        if (download >= 5 && ping <= 150) {
            console.log('Rating: Excellent');
            return { rating: 'Excellent', color: '#4CAF50' };
        }
        if (download >= 2.5 && ping <= 200) {
            console.log('Rating: Very Good');
            return { rating: 'Very Good', color: '#66BB6A' };
        }
        if (download >= 1.5 && ping <= 300) {
            console.log('Rating: Good');
            return { rating: 'Good', color: '#8BC34A' };
        }
        if (download >= 0.8 && ping <= 400) {
            console.log('Rating: Fair');
            return { rating: 'Fair', color: '#FFC107' };
        }
        if (download >= 0.3) {
            console.log('Rating: Acceptable');
            return { rating: 'Acceptable', color: '#FF9800' };
        }
        console.log('Rating: Needs Improvement');
        return { rating: 'Needs Improvement', color: '#F44336' };
    }

    async getHistory(limit = 10) {
        try {
            const response = await fetch(`api/speedtest.php?action=history&limit=${limit}`);
            if (!response.ok) throw new Error('Failed to fetch history');
            
            return await response.json();
        } catch (error) {
            console.error('Failed to fetch speed test history:', error);
            return null;
        }
    }
}

// Global speed test instance
window.speedTestInstance = new SpeedTest();