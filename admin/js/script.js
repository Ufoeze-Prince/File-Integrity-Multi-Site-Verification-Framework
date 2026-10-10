function timeAgo(dateString) {
  const now = new Date();
  const target = new Date(dateString);

  if (isNaN(target)) return "Invalid date";

  let diffMs = target - now; // Positive if future, negative if past
  const isFuture = diffMs > 0;
  diffMs = Math.abs(diffMs); // Use absolute difference for calculations

  const seconds = Math.floor(diffMs / 1000);
  const minutes = Math.floor(seconds / 60);
  const hours = Math.floor(minutes / 60);
  const days = Math.floor(hours / 24);

  const remainingHours = hours % 24;
  const remainingMinutes = minutes % 60;
  const remainingSeconds = seconds % 60;

  // Handle near-zero time
  if (seconds < 5) {
    return isFuture ? "In a moment" : "Just now";
  }

  let parts = [];

  if (days > 0) {
    parts.push(days + (days === 1 ? " day" : " days"));
  }

  if (remainingHours > 0) {
    parts.push(remainingHours + (remainingHours === 1 ? " hour" : " hours"));
  }

  if (remainingMinutes > 0) {
    parts.push(remainingMinutes + (remainingMinutes === 1 ? " minute" : " minutes"));
  }

  if (remainingSeconds > 0 && days === 0 && hours === 0) {
    parts.push(remainingSeconds + (remainingSeconds === 1 ? " second" : " seconds"));
  }

  return parts.join(" ") + (isFuture ? " from now" : " ago");
}
